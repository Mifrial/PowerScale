<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Service\GameNpcFolders;
use Mifrial\Roleplay\Game\Table\GameNpcTable;
use Mifrial\Roleplay\Game\Table\GameSessionTable;
use PHPUnit\Framework\TestCase;

/**
 * Спавн существа на реальной схеме: колонки происхождения и replay команды.
 */
final class GameSpawnBestiaryMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL или skip; ставит таблицу бестиария рядом с игровыми.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $schema = $gateway->open(BestiaryCreatureTable::class)->schema();
        if (!$schema->exists()) {
            $schema->createTable();
        }

        $context = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $context);
        $this->requestContext = $context;
        $context->setActor(new RequestActor($this->ownerUserId, [], false));
    }

    /**
     * Пачка пишется с происхождением; повтор ключа не создаёт новые строки.
     *
     * @return void
     */
    public function testSpawnAndReplay(): void
    {
        [$gameId, $creatureId] = $this->fixture('spawn-a');
        $payload = [
            'gameId' => $gameId,
            'creatureId' => $creatureId,
            'count' => 3,
            'names' => [],
            'idempotencyKey' => 'spawn-key-a',
        ];

        $first = $this->dispatch('game.spawnBestiary', $payload);
        self::assertTrue($first['success'], json_encode($first['error'] ?? [], JSON_UNESCAPED_UNICODE));
        self::assertCount(3, $first['data']['npcIds']);
        $batchId = $first['data']['batchId'];
        self::assertSame($creatureId, $first['data']['creatureId']);

        $replay = $this->dispatch('game.spawnBestiary', $payload);
        self::assertTrue($replay['success']);
        self::assertSame($first['data']['npcIds'], $replay['data']['npcIds']);
        self::assertSame($first['data']['creatureId'], $replay['data']['creatureId']);
        self::assertSame($first['data']['batchId'], $replay['data']['batchId']);

        $rows = $this->npcRows($gameId);
        self::assertCount(3, $rows);
        foreach ($rows as $row) {
            self::assertSame($creatureId, $row['creature_id']);
            self::assertSame($batchId, $row['batch_id']);
        }
        self::assertSame('Волк-мутант #1', $rows[0]['name']);
    }

    /**
     * Спавн создаёт папку «Статисты» и кладёт всех экземпляров в неё.
     *
     * @return void
     */
    public function testSpawnCreatesExtrasFolder(): void
    {
        [$gameId, $creatureId] = $this->fixture('spawn-extras');
        $payload = [
            'gameId' => $gameId,
            'creatureId' => $creatureId,
            'count' => 2,
            'names' => [],
            'idempotencyKey' => 'spawn-key-extras',
        ];
        self::assertTrue($this->dispatch('game.spawnBestiary', $payload)['success']);

        $folders = $this->dispatch('game.getNpcFolders', ['gameId' => $gameId, 'withCounts' => true]);
        self::assertTrue($folders['success']);
        $extras = array_values(array_filter(
            $folders['data']['folders'],
            static fn (array $folder): bool => $folder['code'] === GameNpcFolders::EXTRAS_CODE,
        ));
        self::assertCount(1, $extras);
        self::assertSame(GameNpcFolders::EXTRAS_NAME, $extras[0]['name']);
        self::assertSame('', $extras[0]['parentCode']);
        self::assertSame(2, $extras[0]['count']);
        foreach ($this->npcRows($gameId) as $row) {
            self::assertSame(GameNpcFolders::EXTRAS_CODE, $row['folder_code']);
        }

        $second = [...$payload, 'idempotencyKey' => 'spawn-key-extras-2'];
        self::assertTrue($this->dispatch('game.spawnBestiary', $second)['success']);
        $again = $this->dispatch('game.getNpcFolders', ['gameId' => $gameId]);
        self::assertCount(1, array_filter(
            $again['data']['folders'],
            static fn (array $folder): bool => $folder['code'] === GameNpcFolders::EXTRAS_CODE,
        ));
    }

    /**
     * Тот же ключ с другим телом даёт конфликт.
     *
     * @return void
     */
    public function testSameKeyWithOtherBodyConflicts(): void
    {
        [$gameId, $creatureId] = $this->fixture('spawn-b');
        $payload = [
            'gameId' => $gameId,
            'creatureId' => $creatureId,
            'count' => 2,
            'names' => [],
            'idempotencyKey' => 'spawn-key-b',
        ];

        self::assertTrue($this->dispatch('game.spawnBestiary', $payload)['success']);
        $conflict = $this->dispatch('game.spawnBestiary', [...$payload, 'count' => 3]);

        self::assertFalse($conflict['success']);
        self::assertSame('GAME_CONFLICT', $conflict['error']['code']);
        self::assertCount(2, $this->npcRows($gameId));
    }

    /**
     * Команда уровня игры переживает остановку сессии.
     *
     * @return void
     */
    public function testGameLevelCommandSurvivesStopSession(): void
    {
        [$gameId, $creatureId] = $this->fixture('spawn-c');
        $sessionId = $this->session($gameId);
        $payload = [
            'gameId' => $gameId,
            'creatureId' => $creatureId,
            'count' => 1,
            'names' => [],
            'idempotencyKey' => 'spawn-key-c',
            'sessionId' => $sessionId,
        ];
        self::assertTrue($this->dispatch('game.spawnBestiary', $payload)['success']);

        $gameLevel = [
            'gameId' => $gameId,
            'creatureId' => $creatureId,
            'count' => 1,
            'names' => [],
            'idempotencyKey' => 'spawn-key-game-level',
        ];
        self::assertTrue($this->dispatch('game.spawnBestiary', $gameLevel)['success']);
        self::assertTrue($this->dispatch('game.stopSession', ['gameId' => $gameId])['success']);

        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $commands = new GameCommandRepository($gateway);
        self::assertNull($commands->findByKey($gameId, 'spawn', 'spawn-key-c'));
        self::assertNotNull($commands->findByKey($gameId, 'spawn', 'spawn-key-game-level'));
    }

    /**
     * Готовит игру даже с ревизией и существо.
     *
     * @param string $code Код мира.
     *
     * @return array{int, int} Игра и существо.
     */
    private function fixture(string $code): array
    {
        $world = $this->addWorldWithRevision($code);
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Spawn game',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
        ]));
        return [$gameId, $this->creature($world->getId(), $code)];
    }

    /**
     * Открытая сессия игры.
     *
     * @param int $gameId Игра.
     *
     * @return int Id сессии.
     */
    private function session(int $gameId): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway->open(GameSessionTable::class)->records()->add([
            'game_id' => $gameId,
            'status' => 'open',
            'state_version' => 1,
        ]);
    }

    /**
     * Существо в личной области владельца.
     *
     * @param int $spaceId Мир.
     * @param string $spaceCode Код мира.
     *
     * @return int Id существа.
     */
    private function creature(int $spaceId, string $spaceCode): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway->open(BestiaryCreatureTable::class)->records()->add([
            'name' => 'Волк-мутант',
            'scope' => 'personal',
            'owner_id' => $this->ownerUserId,
            'game_id' => null,
            'base_race_code' => null,
            'source_creature_id' => null,
            'version' => [
                'choices' => [
                    'name' => 'Волк-мутант',
                    'raceCode' => '',
                    'abilities' => [],
                    'inventory' => [],
                    'characteristicPurchases' => [],
                    'customRules' => [],
                    'limits' => [],
                    'money' => 0,
                    'active' => true,
                ],
                'sheet' => [],
                'spaceId' => $spaceId,
                'spaceCode' => $spaceCode,
                'rulesRevision' => 1,
            ],
            'actual_version' => 1,
        ]);
    }

    /**
     * Строки NPC игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function npcRows(int $gameId): array
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $result = $gateway->open(GameNpcTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));

        return array_values(array_filter(
            $result->rows(),
            static fn (array $row): bool => ($row['game_id'] ?? null) === $gameId,
        ));
    }

    /**
     * Выполняет действие.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
