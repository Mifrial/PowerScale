<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Dto\NewGameMember;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use PHPUnit\Framework\TestCase;

/**
 * Папки NPC в MySQL: дерево, перенос с CAS, фильтр списка и права.
 */
final class GameNpcFolderMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL или skip.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $requestContext = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
    }

    /**
     * Дерево пишется, читается со счётчиками и изолировано по игре.
     *
     * @return void
     */
    public function testSaveAndReadTree(): void
    {
        $gameId = $this->prepareGame();
        $folders = $this->tree();
        $saved = $this->dispatch('game.saveNpcFolders', ['gameId' => $gameId, 'folders' => $folders]);
        self::assertTrue($saved['success'], json_encode($saved));

        $read = $this->dispatch('game.getNpcFolders', ['gameId' => $gameId, 'withCounts' => true]);
        self::assertTrue($read['success'], json_encode($read));
        self::assertSame(['town', 'tavern'], array_column($read['data']['folders'], 'code'));
        self::assertSame(['', 'town'], array_column($read['data']['folders'], 'parentCode'));
        self::assertSame(0, $read['data']['folders'][0]['count']);
        self::assertSame(0, $read['data']['folders'][1]['count']);
    }

    /**
     * Создание в папке, фильтр по папкам и перенос с CAS.
     *
     * @return void
     */
    public function testCreateFilterAndMove(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);

        $created = $this->createNpc($gameId, 'Трактирщик', 'tavern');
        self::assertSame('tavern', $created['folderCode']);
        $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $created['npcId']]);
        self::assertSame('tavern', $detail['data']['folderCode']);

        $inTavern = $this->list($gameId, ['folderCodes' => ['tavern']]);
        self::assertSame([$created['npcId']], array_column($inTavern['items'], 'id'));
        self::assertSame([], $this->list($gameId, ['folderCodes' => ['']])['items']);

        $moved = $this->dispatch('game.moveNpcToFolder', [
            'gameId' => $gameId,
            'npcId' => $created['npcId'],
            'folderCode' => 'town',
            'expectedNpcActualVersion' => $created['actualVersion'],
        ]);
        self::assertTrue($moved['success'], json_encode($moved));
        self::assertSame('town', $moved['data']['folderCode']);
        self::assertSame($created['actualVersion'] + 1, $moved['data']['actualVersion']);

        $noop = $this->dispatch('game.moveNpcToFolder', [
            'gameId' => $gameId,
            'npcId' => $created['npcId'],
            'folderCode' => 'town',
            'expectedNpcActualVersion' => $moved['data']['actualVersion'],
        ]);
        self::assertSame($moved['data']['actualVersion'], $noop['data']['actualVersion']);

        $conflict = $this->dispatch('game.moveNpcToFolder', [
            'gameId' => $gameId,
            'npcId' => $created['npcId'],
            'folderCode' => 'tavern',
            'expectedNpcActualVersion' => $created['actualVersion'],
        ]);
        self::assertSame('GAME_CONFLICT', $conflict['error']['code'] ?? null);
    }

    /**
     * Перетаскивание меняет порядок NPC в папке, не трогая версию листа.
     *
     * @return void
     */
    public function testReorderNpcInFolder(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);
        $first = $this->createNpc($gameId, 'Первый', 'town');
        $second = $this->createNpc($gameId, 'Второй', 'town');

        $reordered = $this->dispatch('game.reorderNpc', [
            'gameId' => $gameId,
            'npcId' => $second['npcId'],
            'folderCode' => 'town',
            'targetNpcId' => $first['npcId'],
            'placement' => 'before',
        ]);
        self::assertTrue($reordered['success'], json_encode($reordered));
        $positions = array_column($reordered['data']['positions'], 'sortOrder', 'npcId');
        self::assertSame(0, $positions[$second['npcId']] ?? null);
        self::assertSame(1, $positions[$first['npcId']] ?? null);

        $items = $this->list($gameId, ['folderCodes' => ['town']])['items'];
        $orders = array_column($items, 'sortOrder', 'id');
        self::assertSame(0, $orders[$second['npcId']] ?? null);
        self::assertSame(1, $orders[$first['npcId']] ?? null);
        $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $second['npcId']]);
        self::assertSame($second['actualVersion'], $detail['data']['actualVersion']);
        self::assertSame(0, $detail['data']['sortOrder']);
        self::assertSame('INVALID_PARAMS', $this->dispatch('game.reorderNpc', [
            'gameId' => $gameId,
            'npcId' => $second['npcId'],
            'folderCode' => 'town',
            'targetNpcId' => $first['npcId'],
            'placement' => 'aside',
        ])['error']['code'] ?? null);
    }

    /**
     * Счётчики папок учитывают поиск и теги, как список.
     *
     * @return void
     */
    public function testCountsRespectFilters(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);
        $this->createNpc($gameId, 'Шаша', 'tavern', ['Вор']);
        $this->createNpc($gameId, 'Стражник', 'town');
        $this->createNpc($gameId, 'Шаша Вторая', 'town');

        $counts = fn (array $filter): array => array_column(
            $this->dispatch('game.getNpcFolders', array_merge(
                ['gameId' => $gameId, 'withCounts' => true],
                $filter,
            ))['data']['folders'],
            'count',
            'code',
        );

        self::assertSame(['town' => 2, 'tavern' => 1], $counts([]));
        self::assertSame(['town' => 1, 'tavern' => 1], $counts(['query' => 'Шаша']));
        self::assertSame(['town' => 0, 'tavern' => 1], $counts(['tags' => ['Вор']]));
        self::assertSame(['town' => 0, 'tavern' => 0], $counts(['query' => 'Шаша', 'tags' => ['Страж']]));
    }

    /**
     * Удаление папки обнуляет folder_code, но не удаляет NPC.
     *
     * @return void
     */
    public function testRemovingFolderKeepsNpc(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);
        $created = $this->createNpc($gameId, 'Страж', 'tavern');

        self::assertTrue($this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => [$this->tree()[0]],
        ])['success']);

        $detail = $this->dispatch('game.getNpc', ['gameId' => $gameId, 'npcId' => $created['npcId']]);
        self::assertSame('', $detail['data']['folderCode']);
        self::assertCount(1, $this->list($gameId)['items']);
    }

    /**
     * Игрок не может менять структуру; битое дерево — INVALID_PARAMS.
     *
     * @return void
     */
    public function testPermissionsAndInvalidTree(): void
    {
        $gameId = $this->prepareGame();
        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'pl', 'name' => 'Pl']);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $playerId,
            'role' => 'player',
        ]));
        $this->setActor($playerId, []);
        self::assertSame('GAME_NOT_FOUND', $this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['error']['code'] ?? null);

        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        self::assertSame('INVALID_PARAMS', $this->dispatch('game.saveNpcFolders', [
            'gameId' => $gameId,
            'folders' => [
                ['code' => 'a', 'name' => 'A', 'parentCode' => 'нет'],
            ],
        ])['error']['code'] ?? null);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tree(): array
    {
        return [
            ['code' => 'town', 'name' => 'Город', 'description' => '', 'parentCode' => '', 'sortOrder' => 0, 'icon' => ''],
            ['code' => 'tavern', 'name' => 'Трактир', 'description' => '', 'parentCode' => 'town', 'sortOrder' => 0, 'icon' => ''],
        ];
    }

    /**
     * @param int $gameId Игра.
     * @param string $name Имя.
     * @param string $folderCode Папка.
     * @param array<int, string> $tags Теги.
     *
     * @return array<string, mixed> Строка.
     */
    private function createNpc(int $gameId, string $name, string $folderCode, array $tags = []): array
    {
        $response = $this->dispatch('game.createNpc', [
            'gameId' => $gameId,
            'name' => $name,
            'visibility' => ['scope' => 'all', 'userIds' => [], 'sections' => []],
            'tags' => $tags,
            'folderCode' => $folderCode,
        ]);
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
    }

    /**
     * @param int $gameId Игра.
     * @param array<string, mixed> $extra Фильтр.
     *
     * @return array<string, mixed> Страница.
     */
    private function list(int $gameId, array $extra = []): array
    {
        $response = $this->dispatch('game.getNpcList', array_merge(['gameId' => $gameId], $extra));
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
    }

    /**
     * @param string $status Статус.
     *
     * @return int Игра.
     */
    private function prepareGame(string $status = 'draft'): int
    {
        $world = $this->addWorldWithRevision('folder-world');
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Folder Tale',
            'status' => $status,
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);

        return $gameId;
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $permissionKeys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $permissionKeys): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, $permissionKeys, false));
    }

    /**
     * @param string $action Код.
     * @param mixed $payload Вход.
     *
     * @return array<string, mixed> Ответ.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
