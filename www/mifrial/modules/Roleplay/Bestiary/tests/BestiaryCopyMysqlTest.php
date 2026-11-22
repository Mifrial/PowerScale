<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTagTable;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Tests\GameMysqlFixture;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use PHPUnit\Framework\TestCase;

/**
 * Перенос существа на реальной схеме: lineage и метки целевой области.
 */
final class BestiaryCopyMysqlTest extends TestCase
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
        foreach ([BestiaryCreatureTable::class, BestiaryCreatureTagTable::class] as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if (!$schema->exists()) {
                $schema->createTable();
            }
        }

        $context = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $context);
        $this->requestContext = $context;
        $context->setActor(new RequestActor($this->ownerUserId, [], false));
    }

    /**
     * Копия в личную область другого мира хранит происхождение и не трогает исходник.
     *
     * @return void
     */
    public function testCopyToAnotherWorldKeepsLineage(): void
    {
        $sourceWorld = $this->addWorldWithRevision('copy-source');
        $targetWorld = $this->addWorldWithRevision('copy-target');
        $sourceId = $this->creature($sourceWorld->getId(), 'copy-source');
        $sourceBefore = $this->row($sourceId);

        $response = $this->dispatch('bestiary.copyTo', [
            'creatureId' => $sourceId,
            'targetScope' => 'personal',
            'targetSpaceId' => $targetWorld->getId(),
            'targetRevision' => 1,
        ]);
        self::assertTrue($response['success'], json_encode($response['error'] ?? [], JSON_UNESCAPED_UNICODE));
        self::assertSame([], $response['data']['conflicts']);

        $copy = $response['data']['creature'];
        self::assertNotSame($sourceId, $copy['id']);
        self::assertSame('personal', $copy['scope']);
        self::assertSame($sourceId, $copy['sourceCreatureId']);
        self::assertSame($this->ownerUserId, $copy['ownerId']);
        self::assertSame($targetWorld->getId(), $copy['version']['spaceId']);
        self::assertSame('copy-target', $copy['version']['spaceCode']);
        self::assertSame($sourceBefore, $this->row($sourceId));

        $copyRow = $this->row($copy['id']);
        self::assertSame($sourceId, $copyRow['source_creature_id']);
        self::assertSame(1, $copyRow['actual_version']);
    }

    /**
     * Копия в игру берёт мир и ревизию из игры.
     *
     * @return void
     */
    public function testCopyToGameUsesGameLabels(): void
    {
        $world = $this->addWorldWithRevision('copy-game');
        $sourceId = $this->creature($world->getId(), 'copy-game');
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Copy target',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
        ]));

        $response = $this->dispatch('bestiary.copyTo', [
            'creatureId' => $sourceId,
            'targetScope' => 'game',
            'gameId' => $gameId,
        ]);
        self::assertTrue($response['success'], json_encode($response['error'] ?? [], JSON_UNESCAPED_UNICODE));
        $copy = $response['data']['creature'];
        self::assertSame('game', $copy['scope']);
        self::assertSame($gameId, $copy['gameId']);
        self::assertSame($world->getId(), $copy['version']['spaceId']);
        self::assertSame(1, $copy['version']['rulesRevision']);
    }

    /**
     * Существо второй ревизии ремапится в целевую ревизию.
     *
     * @return void
     */
    public function testCopyAcrossRevisions(): void
    {
        $world = $this->addWorldWithRevision('copy-revision');
        $sourceId = $this->creature($world->getId(), 'copy-revision', 1);
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('orc', new RuleVersionBody('ability', 'Orc', '', [], [], [], 'needs_work')),
        ]);

        $response = $this->dispatch('bestiary.copyTo', [
            'creatureId' => $sourceId,
            'targetScope' => 'personal',
            'targetSpaceId' => $world->getId(),
            'targetRevision' => 2,
        ]);
        self::assertTrue($response['success'], json_encode($response['error'] ?? [], JSON_UNESCAPED_UNICODE));
        self::assertSame(2, $response['data']['creature']['version']['rulesRevision']);
    }

    /**
     * Создаёт существо в таблице.
     *
     * @param int $spaceId Мир.
     * @param string $spaceCode Код мира.
     * @param int $revision Ревизия.
     *
     * @return int Id существа.
     */
    private function creature(int $spaceId, string $spaceCode, int $revision = 1): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return $gateway->open(BestiaryCreatureTable::class)->records()->add([
            'name' => 'Волк',
            'scope' => 'personal',
            'owner_id' => $this->ownerUserId,
            'game_id' => null,
            'base_race_code' => null,
            'source_creature_id' => null,
            'version' => [
                'choices' => [
                    'name' => 'Волк',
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
                'rulesRevision' => $revision,
            ],
            'actual_version' => 1,
        ]);
    }

    /**
     * Reads a creature row.
     *
     * @param int $creatureId Id.
     *
     * @return array<string, mixed> Строка.
     */
    private function row(int $creatureId): array
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $row = $gateway->open(BestiaryCreatureTable::class)->records()->getById($creatureId);
        self::assertIsArray($row);
        unset($row['created_at'], $row['updated_at']);

        return $row;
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
