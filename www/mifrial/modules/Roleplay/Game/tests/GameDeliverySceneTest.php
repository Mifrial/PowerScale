<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Dto\NewGameMember;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Service\GameDeliveryPortFactory;
use Mifrial\Roleplay\Game\Service\GameScenePieceOwners;
use Mifrial\Roleplay\Game\Service\GameScenePieceReader;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * SSE-дескриптор сцены и точечная загрузка фигур.
 */
final class GameDeliverySceneTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL, таблицы локаций и HTTP-актор.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $this->installSceneTables();
        $requestContext = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
    }

    /**
     * Снимает таблицы локаций, чтобы не мешать следующему классу.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $gateway = $this->smartTableGateway;
        if (!$gateway instanceof ISmartTableGateway) {
            return;
        }

        foreach (array_reverse(SceneSchema::getTableClasses()) as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->deleteTable();
            }
        }
    }

    /**
     * Ведущий видит все фигуры, игрок — только видимые и свои скрытые.
     *
     * @return void
     */
    public function testDescriptorFiltersHiddenPieces(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $this->readyScene($sceneId);
        $playerId = $this->player($gameId, 'pl');
        $playerRowId = $this->admitFor($gameId, $world->getId(), $playerId, 'Hero');

        $visible = $this->addPiece($sceneId, ['piece_kind' => 'decor', 'label' => 'Barrel']);
        $hiddenMaster = $this->addPiece($sceneId, [
            'piece_kind' => 'decor',
            'label' => 'Crate',
            'is_hidden' => true,
        ]);
        $hiddenPlayer = $this->addPiece($sceneId, [
            'piece_kind' => 'character',
            'actor_kind' => 'character',
            'actor_id' => $playerRowId,
            'label' => '',
            'is_hidden' => true,
        ]);
        $scene = $this->scene($sceneId);
        $owners = (new GameScenePieceOwners(new GameCharacterRepository($this->gateway())))
            ->map($gameId, [$hiddenPlayer]);
        $change = GameSceneChange::create($scene, [$visible, $hiddenMaster, $hiddenPlayer], [], $owners);

        $this->mutator()->announce($gameId, null, 'scene-descriptor', ['sceneId' => $sceneId], $change);

        $masterFrame = $this->delivery()->tail($gameId, $this->ownerUserId, false, 0);
        $masterDescriptor = $this->lastSceneDescriptor($masterFrame);
        self::assertNotNull($masterDescriptor);
        self::assertSame(
            [$visible->getId(), $hiddenMaster->getId(), $hiddenPlayer->getId()],
            $masterDescriptor['changed']['pieces'],
        );

        $playerFrame = $this->delivery()->tail($gameId, $playerId, false, 0);
        $playerDescriptor = $this->lastSceneDescriptor($playerFrame);
        self::assertNotNull($playerDescriptor);
        self::assertSame([$visible->getId(), $hiddenPlayer->getId()], $playerDescriptor['changed']['pieces']);
        self::assertNotContains($hiddenMaster->getId(), $playerDescriptor['changed']['pieces']);
        self::assertArrayNotHasKey('visibility', $playerDescriptor);
    }

    /**
     * Событие только со скрытой чужой фигурой чужому игроку не уходит.
     *
     * @return void
     */
    public function testHiddenOnlyEventIsDropped(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $this->readyScene($sceneId);
        $playerId = $this->player($gameId, 'pl');
        $cursor = $this->delivery()->tail($gameId, $playerId, false, null)['cursor'];
        $hidden = $this->addPiece($sceneId, [
            'piece_kind' => 'decor',
            'label' => 'Trap',
            'is_hidden' => true,
        ]);
        $scene = $this->scene($sceneId);
        $this->mutator()->announce(
            $gameId,
            null,
            'scene-hidden',
            ['sceneId' => $sceneId],
            GameSceneChange::create($scene, [$hidden]),
        );

        $frame = $this->delivery()->tail($gameId, $playerId, false, $cursor);
        self::assertNull($this->lastSceneDescriptor($frame));

        $masterFrame = $this->delivery()->tail($gameId, $this->ownerUserId, false, $cursor);
        self::assertNotNull($this->lastSceneDescriptor($masterFrame));
    }

    /**
     * Точечная загрузка отдаёт только видимые фигуры и считает canMove.
     *
     * @return void
     */
    public function testPieceReaderLoadsByIdsAndHidesForeign(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $this->readyScene($sceneId);
        $playerId = $this->player($gameId, 'pl');
        $playerRowId = $this->admitFor($gameId, $world->getId(), $playerId, 'Hero');
        $visible = $this->addPiece($sceneId, ['piece_kind' => 'decor', 'label' => 'Barrel']);
        $hidden = $this->addPiece($sceneId, [
            'piece_kind' => 'decor',
            'label' => 'Trap',
            'is_hidden' => true,
        ]);
        $own = $this->addPiece($sceneId, [
            'piece_kind' => 'character',
            'actor_kind' => 'character',
            'actor_id' => $playerRowId,
            'label' => '',
        ]);

        $reader = $this->reader();
        $master = $reader->load($this->actor(), $sceneId, null);
        self::assertCount(3, $master);

        $player = new RequestActor($playerId, [], false);
        $byId = [];
        foreach ($reader->load($player, $sceneId, null) as $piece) {
            $byId[$piece['id']] = $piece;
        }

        self::assertArrayHasKey($visible->getId(), $byId);
        self::assertArrayHasKey($own->getId(), $byId);
        self::assertArrayNotHasKey($hidden->getId(), $byId);
        self::assertTrue($byId[$own->getId()]['canMove']);

        $only = $reader->load($player, $sceneId, [$hidden->getId(), $visible->getId()]);
        self::assertCount(1, $only);
        self::assertSame($visible->getId(), $only[0]['id']);
    }

    /**
     * Мир с расой на второй ревизии.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithRace(): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('scene-delivery');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
        ]);

        return $world;
    }

    /**
     * Игра в процессе с всеобщей видимостью.
     *
     * @param int $spaceId Мир.
     *
     * @return int Игра.
     */
    private function createGame(int $spaceId): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Scene game',
            'status' => 'in_process',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $spaceId,
            'rulesRevision' => 2,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Сцена из локации.
     *
     * @param int $gameId Игра.
     *
     * @return int Id сцены.
     */
    private function createScene(int $gameId): int
    {
        $locationId = $this->gateway()->open(SceneLocationTable::class)->records()->add([
            'owner_id' => $this->ownerUserId,
            'name' => 'Mill',
            'description' => '',
            'resolution' => 64,
            'schema_version' => 1,
            'lighting' => 'day',
            'weather' => 'none',
            'is_archived' => false,
            'version' => 1,
        ]);
        $this->gateway()->open(SceneBoardTable::class)->records()->add([
            'location_id' => $locationId,
            'name' => 'Ground',
            'sort_order' => 0,
            'base_file_id' => null,
            'base_file_width' => null,
            'base_file_height' => null,
            'bound_width' => 640,
            'bound_height' => 480,
            'occupancy_cell' => 16,
            'z_quantum' => 16,
            'grid_step' => 32,
        ]);

        return $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId)
            ->getScene()
            ->getId();
    }

    /**
     * Переводит сцену в `preparing`.
     *
     * @param int $sceneId Сцена.
     *
     * @return void
     */
    private function readyScene(int $sceneId): void
    {
        $scene = $this->scene($sceneId);
        $this->factory()->createState($this->gameApplication()->getLocator())->setPhase(
            $this->actor(),
            $sceneId,
            $scene->getStateVersion(),
            'preparing',
        );
    }

    /**
     * Учётка игрока и членство в игре.
     *
     * @param int $gameId Игра.
     * @param string $login Логин.
     *
     * @return int Id учётки.
     */
    private function player(int $gameId, string $login): int
    {
        $userId = $this->gameUserAccounts()->addFromInput(['login' => $login, 'name' => $login]);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $userId,
            'role' => 'player',
        ]));

        return $userId;
    }

    /**
     * Персонаж игрока, допущенный в игру.
     *
     * @param int $gameId Игра.
     * @param int $spaceId Мир.
     * @param int $ownerId Владелец.
     * @param string $name Имя.
     *
     * @return int Id строки `game_character`.
     */
    private function admitFor(int $gameId, int $spaceId, int $ownerId, string $name): int
    {
        $characterId = $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $ownerId,
            'spaceId' => $spaceId,
            'rulesRevision' => 1,
            'name' => $name,
            'choices' => ['race' => 'human'],
            'sheet' => ['hp' => 1],
            'visibilityFields' => [],
            'active' => true,
        ]));
        $this->characterFacade()->replaceMigrated($characterId, $name, true, [
            'name' => $name,
            'raceCode' => 'human',
            'abilities' => [],
            'inventory' => [],
            'characteristicPurchases' => [['characteristicCode' => 'strength', 'cost' => 2]],
            'customRules' => [],
            'active' => true,
        ], [], 2, 1);
        $this->membershipFacade()->submit($gameId, $characterId, $ownerId);
        $this->membershipFacade()->approve($gameId, $characterId, 2, 1);

        return (new GameCharacterRepository($this->gateway()))
            ->getByPair($gameId, $characterId)
            ->getId();
    }

    /**
     * Фигура сцены.
     *
     * @param int $sceneId Сцена.
     * @param array<string, mixed> $fields Поля.
     *
     * @return \Mifrial\Roleplay\Game\Dto\GamePieceRecord Фигура.
     */
    private function addPiece(int $sceneId, array $fields): \Mifrial\Roleplay\Game\Dto\GamePieceRecord
    {
        $pieces = new GamePieceRepository($this->gateway());

        return $pieces->getById($pieces->add($sceneId, array_merge([
            'piece_kind' => 'decor',
            'label' => '',
            'control_mode' => 'master',
            'control_user_ids' => [],
            'is_hidden' => false,
        ], $fields)));
    }

    /**
     * Последний SSE-дескриптор сцены.
     *
     * @param array{cursor: int, events: array<int, array<string, mixed>>} $frame Кадр.
     *
     * @return array<string, mixed>|null Дескриптор.
     */
    private function lastSceneDescriptor(array $frame): ?array
    {
        $found = null;
        foreach ($frame['events'] as $event) {
            if (($event['source'] ?? null) !== 'scene') {
                continue;
            }

            $keys = $event['keys'] ?? [];
            if (is_array($keys) && is_array($keys[0] ?? null)) {
                $found = $keys[0];
            }
        }

        return $found;
    }

    /**
     * Сцена из репозитория.
     *
     * @param int $sceneId Сцена.
     *
     * @return \Mifrial\Roleplay\Game\Dto\GameSceneRecord Сцена.
     */
    private function scene(int $sceneId): \Mifrial\Roleplay\Game\Dto\GameSceneRecord
    {
        return (new GameSceneRepository($this->gateway()))->getById($sceneId);
    }

    /**
     * Журнал изменений сцены.
     *
     * @return \Mifrial\Roleplay\Game\Service\GameSceneMutator Журнал.
     */
    private function mutator(): \Mifrial\Roleplay\Game\Service\GameSceneMutator
    {
        return $this->factory()->createMutator($this->gameApplication()->getLocator());
    }

    /**
     * Доставка.
     *
     * @return \Mifrial\Roleplay\Game\Interface\Service\IGameDelivery Доставка.
     */
    private function delivery(): \Mifrial\Roleplay\Game\Interface\Service\IGameDelivery
    {
        return (new GameDeliveryPortFactory())->create($this->gameApplication()->getLocator());
    }

    /**
     * Точечное чтение фигур.
     *
     * @return GameScenePieceReader Чтение.
     */
    private function reader(): GameScenePieceReader
    {
        return $this->factory()->createPieceReader($this->gameApplication()->getLocator());
    }

    /**
     * Устанавливает таблицы локаций.
     *
     * @return void
     */
    private function installSceneTables(): void
    {
        $gateway = $this->gateway();
        foreach (SceneSchema::getTableClasses() as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->forceUpdateTable();
                continue;
            }

            $schema->createTable();
        }
    }

    /**
     * Шлюз SmartTable.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }

    /**
     * Фабрика сцены.
     *
     * @return GameScenePortFactory Фабрика.
     */
    private function factory(): GameScenePortFactory
    {
        return new GameScenePortFactory();
    }

    /**
     * Актор-владелец с обходом ACL.
     *
     * @return RequestActor Актор.
     */
    private function actor(): RequestActor
    {
        return new RequestActor($this->ownerUserId, [], true);
    }
}
