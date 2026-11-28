<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Service\ScenePortFactory;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneElementTable;
use Mifrial\Roleplay\Scene\Table\SceneEnclosureTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * Копия локации в игровую сцену и запись её геометрии.
 */
final class GameSceneCopyMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?RequestActor $actor = null;

    /**
     * MySQL, схема локаций и актор-владелец.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $this->installSceneTables();
        $this->actor = new RequestActor($this->ownerUserId, [], true);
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
     * Копия сохраняет исходные id, версию и независимую геометрию.
     *
     * @return void
     */
    public function testCopyKeepsGeometryAndSourceVersion(): void
    {
        $gameId = $this->createGame();
        $locationId = $this->createLocation();
        $groundId = $this->addBoard($locationId, 'Ground', 0);
        $atticId = $this->addBoard($locationId, 'Attic', 1);
        $this->addElement($groundId, $atticId);
        $this->addEnclosure($groundId, $atticId);

        $detail = $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId, 'Mill copy');
        $scene = $detail->getScene();
        self::assertSame('Mill copy', $scene->getName());
        self::assertSame('draft', $scene->getStatus());
        self::assertSame($gameId, $scene->getGameId());
        self::assertSame($locationId, $scene->getSourceLocationId());
        self::assertSame(3, $scene->getSourceVersion());
        self::assertSame(1, $scene->getGeometryVersion());
        self::assertSame(1, $scene->getStateVersion());
        self::assertCount(2, $detail->getBoards());
        self::assertSame(['Ground', 'Attic'], array_map(
            static fn ($board): string => $board->getName(),
            $detail->getBoards(),
        ));
        self::assertCount(1, $detail->getElements());
        self::assertCount(1, $detail->getEnclosures());
        self::assertSame(
            $detail->getBoards()[1]->getId(),
            $detail->getElements()[0]->getTargetBoardId(),
        );
        self::assertSame(
            $detail->getBoards()[0]->getId(),
            $detail->getEnclosures()[0]->getParentBoardId(),
        );
        self::assertSame(
            $detail->getBoards()[1]->getId(),
            $detail->getEnclosures()[0]->getChildBoardId(),
        );

        $view = $this->factory()->createViewAssembler($this->gameApplication()->getLocator())
            ->assembleGeometry($detail);
        self::assertSame('Mill copy', $view['name']);
        self::assertTrue($view['canEdit']);
        self::assertSame('Ground', $view['boards'][0]['name']);
        self::assertSame('obstacle', $view['elements'][0]['kind']);
        self::assertSame(1, $view['geometryVersion']);
    }

    /**
     * Копия не зависит от последующих правок исходной локации.
     *
     * @return void
     */
    public function testCopyDoesNotFollowSourceEdits(): void
    {
        $gameId = $this->createGame();
        $locationId = $this->createLocation();
        $groundId = $this->addBoard($locationId, 'Ground', 0);
        $detail = $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId);
        $this->gateway()->open(SceneBoardTable::class)->records()->update($groundId, ['name' => 'Changed']);

        $reloaded = $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $detail->getScene()->getId());
        self::assertSame('Ground', $reloaded->getBoards()[0]->getName());
    }

    /**
     * Запись геометрии поднимает версию, удаляет пропавшие строки и держит CAS.
     *
     * @return void
     */
    public function testWriterUpdatesGeometryAndRejectsStaleVersion(): void
    {
        $gameId = $this->createGame();
        $locationId = $this->createLocation();
        $groundId = $this->addBoard($locationId, 'Ground', 0);
        $atticId = $this->addBoard($locationId, 'Attic', 1);
        $this->addElement($groundId, $atticId);
        $this->addEnclosure($groundId, $atticId);
        $detail = $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId);
        $sceneId = $detail->getScene()->getId();
        $copyGroundId = $detail->getBoards()[0]->getId();
        $snapshot = [
            'name' => 'Mill edited',
            'description' => 'After edit',
            'resolution' => 64,
            'schemaVersion' => 1,
            'lighting' => 'night',
            'weather' => 'none',
            'boards' => [
                $this->boardRow($copyGroundId, 'Ground edited'),
            ],
            'elements' => [
                [
                    'id' => -1,
                    'boardId' => $copyGroundId,
                    'kind' => 'marker',
                    'shape' => ['shape' => 'point', 'x' => 10, 'y' => 20],
                    'props' => [],
                    'sortOrder' => 0,
                    'targetBoardId' => null,
                    'assetFileId' => null,
                ],
            ],
            'enclosures' => [],
        ];
        $version = $this->factory()->createWriter($this->gameApplication()->getLocator())
            ->write($this->actor(), $sceneId, 1, $snapshot);
        self::assertSame(2, $version);

        $reloaded = $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $sceneId);
        self::assertSame('Mill edited', $reloaded->getScene()->getName());
        self::assertSame(2, $reloaded->getScene()->getGeometryVersion());
        self::assertSame(1, $reloaded->getScene()->getStateVersion());
        self::assertCount(1, $reloaded->getBoards());
        self::assertSame('Ground edited', $reloaded->getBoards()[0]->getName());
        self::assertCount(1, $reloaded->getElements());
        self::assertSame('marker', $reloaded->getElements()[0]->getKind());
        self::assertCount(0, $reloaded->getEnclosures());

        try {
            $this->factory()->createWriter($this->gameApplication()->getLocator())
                ->write($this->actor(), $sceneId, 1, $snapshot);
            self::fail('Stale geometry version must conflict');
        } catch (GameSceneConflictException $exception) {
            self::assertSame(2, $exception->getErrorDetails()['currentGeometryVersion']);
        }
    }

    /**
     * Хранилище пишет зону через общий валидатор и держит CAS.
     *
     * @return void
     */
    public function testDocumentStoreSavesDeployZone(): void
    {
        $gameId = $this->createGame();
        $locationId = $this->createLocation();
        $this->addBoard($locationId, 'Ground', 0);
        $detail = $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId);
        $sceneId = $detail->getScene()->getId();
        $copyBoardId = $detail->getBoards()[0]->getId();
        $locator = $this->gameApplication()->getLocator();
        $data = $this->factory()->createSaveValidator($locator)->validate(
            $this->snapshot($copyBoardId, [$this->zoneRow($copyBoardId)]),
        );
        $store = $this->factory()->createDocumentStore($locator);

        self::assertSame($sceneId, $store->write($this->actor(), $sceneId, 1, $data));

        $reloaded = $this->factory()->createDetail($locator)->load($this->actor(), $sceneId);
        self::assertSame(2, $reloaded->getScene()->getGeometryVersion());
        self::assertSame(1, $reloaded->getScene()->getStateVersion());
        self::assertCount(1, $reloaded->getElements());
        self::assertSame('deploy_zone', $reloaded->getElements()[0]->getKind());
        self::assertSame('East', $reloaded->getElements()[0]->getProps()['label']);
        self::assertSame('#00FFAA', $reloaded->getElements()[0]->getProps()['color']);

        try {
            $store->write($this->actor(), $sceneId, 1, $data);
            self::fail('Stale geometry version must conflict');
        } catch (GameSceneConflictException $exception) {
            self::assertSame(2, $exception->getErrorDetails()['currentGeometryVersion']);
        }
    }

    /**
     * Локационная политика не знает зону развёртывания.
     *
     * @return void
     */
    public function testLocationPolicyRejectsDeployZone(): void
    {
        $gameId = $this->createGame();
        $locationId = $this->createLocation();
        $this->addBoard($locationId, 'Ground', 0);
        $detail = $this->factory()->createCopy($this->gameApplication()->getLocator())
            ->copy($this->actor(), $gameId, $locationId);
        $copyBoardId = $detail->getBoards()[0]->getId();
        $locator = $this->gameApplication()->getLocator();
        $sceneFactory = new ScenePortFactory();
        $validator = $sceneFactory->createSaveValidator(
            $locator,
            $sceneFactory->createElementKindPolicy($locator),
        );

        $this->expectException(SceneInvalidException::class);
        $validator->validate($this->snapshot($copyBoardId, [$this->zoneRow($copyBoardId)]));
    }

    /**
     * Хранилище не создаёт сцену и требует версию геометрии.
     *
     * @return void
     */
    public function testDocumentStoreRequiresSceneAndVersion(): void
    {
        $store = $this->factory()->createDocumentStore($this->gameApplication()->getLocator());

        try {
            $store->write($this->actor(), null, 1, []);
            self::fail('New game scene must be rejected');
        } catch (GameInvalidException) {
            self::assertTrue(true);
        }

        try {
            $store->write($this->actor(), 1, null, []);
            self::fail('Missing geometry version must be rejected');
        } catch (GameInvalidException) {
            self::assertTrue(true);
        }
    }

    /**
     * Снимок игровой сцены с элементами.
     *
     * @param int $boardId Поле.
     * @param array<int, array<string, mixed>> $elements Элементы.
     *
     * @return array<string, mixed> Снимок.
     */
    private function snapshot(int $boardId, array $elements): array
    {
        return [
            'name' => 'Mill zones',
            'description' => 'Deployment',
            'resolution' => 64,
            'schemaVersion' => 1,
            'lighting' => 'day',
            'weather' => 'none',
            'boards' => [$this->boardRow($boardId, 'Ground')],
            'elements' => $elements,
            'enclosures' => [],
        ];
    }

    /**
     * Зона развёртывания.
     *
     * @param int $boardId Поле.
     *
     * @return array<string, mixed> Строка элемента.
     */
    private function zoneRow(int $boardId): array
    {
        return [
            'id' => -1,
            'boardId' => $boardId,
            'kind' => 'deploy_zone',
            'shape' => [
                'type' => 'polygon',
                'points' => [[10, 10], [110, 10], [110, 110]],
            ],
            'props' => ['label' => 'East', 'color' => '#00ffaa'],
            'sortOrder' => 0,
            'targetBoardId' => null,
        ];
    }

    /**
     * Строка поля снимка.
     *
     * @param int $boardId Id.
     * @param string $name Имя.
     *
     * @return array<string, mixed> Строка.
     */
    private function boardRow(int $boardId, string $name): array
    {
        return [
            'id' => $boardId,
            'name' => $name,
            'sortOrder' => 0,
            'baseFileId' => null,
            'baseFileWidth' => null,
            'baseFileHeight' => null,
            'boundWidth' => 640,
            'boundHeight' => 480,
            'occupancyCell' => 16,
            'zQuantum' => 16,
            'gridStep' => 32,
        ];
    }

    /**
     * Ставит таблицы `scene_*`.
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
     * Шлюз таблиц.
     *
     * @return ISmartTableGateway Шлюз.
     */
    private function gateway(): ISmartTableGateway
    {
        self::assertInstanceOf(ISmartTableGateway::class, $this->smartTableGateway);

        return $this->smartTableGateway;
    }

    /**
     * Фабрика сервисов сцены.
     *
     * @return GameScenePortFactory Фабрика.
     */
    private function factory(): GameScenePortFactory
    {
        return new GameScenePortFactory();
    }

    /**
     * Актор-владелец.
     *
     * @return RequestActor Актор.
     */
    private function actor(): RequestActor
    {
        self::assertInstanceOf(RequestActor::class, $this->actor);

        return $this->actor;
    }

    /**
     * Игра в мире с ревизией.
     *
     * @return int Id игры.
     */
    private function createGame(): int
    {
        $world = $this->addWorldWithRevision('scene');

        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Scene game',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $world->getId(),
            'rulesRevision' => 1,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Локация с версией 3.
     *
     * @return int Id локации.
     */
    private function createLocation(): int
    {
        return $this->gateway()->open(SceneLocationTable::class)->records()->add([
            'owner_id' => $this->ownerUserId,
            'name' => 'Old mill',
            'description' => 'Two floors',
            'resolution' => 64,
            'schema_version' => 1,
            'lighting' => 'dusk',
            'weather' => 'rain',
            'is_archived' => false,
            'version' => 3,
        ]);
    }

    /**
     * Поле локации.
     *
     * @param int $locationId Локация.
     * @param string $name Имя.
     * @param int $sortOrder Порядок.
     *
     * @return int Id поля.
     */
    private function addBoard(int $locationId, string $name, int $sortOrder): int
    {
        return $this->gateway()->open(SceneBoardTable::class)->records()->add([
            'location_id' => $locationId,
            'name' => $name,
            'sort_order' => $sortOrder,
            'base_file_id' => null,
            'base_file_width' => null,
            'base_file_height' => null,
            'bound_width' => 640,
            'bound_height' => 480,
            'occupancy_cell' => 16,
            'z_quantum' => 16,
            'grid_step' => 32,
        ]);
    }

    /**
     * Элемент с целевым полем.
     *
     * @param int $boardId Поле.
     * @param int $targetBoardId Целевое поле.
     *
     * @return void
     */
    private function addElement(int $boardId, int $targetBoardId): void
    {
        $this->gateway()->open(SceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'obstacle',
            'shape' => ['shape' => 'rect', 'x' => 10, 'y' => 10, 'width' => 20, 'height' => 20],
            'props' => ['height' => 32],
            'sort_order' => 0,
            'target_board_id' => $targetBoardId,
            'asset_file_id' => null,
        ]);
    }

    /**
     * Вложение верхнего поля.
     *
     * @param int $parentBoardId Родитель.
     * @param int $childBoardId Ребёнок.
     *
     * @return void
     */
    private function addEnclosure(int $parentBoardId, int $childBoardId): void
    {
        $this->gateway()->open(SceneEnclosureTable::class)->records()->add([
            'parent_board_id' => $parentBoardId,
            'child_board_id' => $childBoardId,
            'footprint' => ['shape' => 'rect', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 100],
            'elevation' => 16,
            'label' => 'Attic',
            'sort_order' => 0,
        ]);
    }
}
