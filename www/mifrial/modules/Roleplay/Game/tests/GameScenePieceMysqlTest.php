<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Game\Table\GamePieceTable;
use Mifrial\Roleplay\Game\Table\GameSceneBoardTable;
use Mifrial\Roleplay\Game\Table\GameSceneElementTable;
use Mifrial\Roleplay\Game\Table\GameSceneTable;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * Ростер, фазы, права и CAS фигур игровой сцены.
 */
final class GameScenePieceMysqlTest extends TestCase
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
     * Состав создаёт фигуры, сохраняет позицию и снимает ушедших.
     *
     * @return void
     */
    public function testRosterCreatesPiecesAndKeepsPlacement(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, $this->ownerUserId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');

        $pieces = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            2,
            [
                ['kind' => 'character', 'id' => $characterId],
                ['kind' => 'npc', 'id' => $npcId],
            ],
        );

        self::assertCount(2, $pieces);
        self::assertSame(['character', 'npc'], array_map(
            static fn (GamePieceRecord $piece): string => $piece->getPieceKind(),
            $pieces,
        ));
        self::assertFalse($pieces[0]->isPlaced());
        self::assertSame('Guard', $pieces[1]->getLabel());
        self::assertSame(3, $this->stateVersion($sceneId));

        $boardId = $this->sceneBoard($sceneId);
        $this->factory()->createPieces($locator)->movePiece(
            $this->actor(),
            $pieces[0]->getId(),
            1,
            $boardId,
            50,
            60,
        );
        $same = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            3,
            [
                ['kind' => 'character', 'id' => $characterId],
                ['kind' => 'npc', 'id' => $npcId],
            ],
        );
        self::assertSame($pieces[0]->getId(), $same[0]->getId());
        self::assertSame(2, $same[0]->getVersion());
        self::assertTrue($same[0]->isPlaced());
        self::assertSame([$boardId, 50, 60], [
            $same[0]->getBoardId(),
            $same[0]->getX(),
            $same[0]->getY(),
        ]);

        $withoutNpc = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            4,
            [['kind' => 'character', 'id' => $characterId]],
        );
        self::assertCount(1, $withoutNpc);
        self::assertSame(5, $this->stateVersion($sceneId));
    }

    /**
     * Ростер пишет рост, базу и производный радиус персонажа и NPC.
     *
     * @return void
     */
    public function testRosterWritesBodyGeometry(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, $this->ownerUserId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');

        $pieces = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            2,
            [
                ['kind' => 'character', 'id' => $characterId],
                ['kind' => 'npc', 'id' => $npcId],
            ],
        );

        self::assertCount(2, $pieces);
        foreach ($pieces as $piece) {
            // У персонажа есть лист с ростом; у NPC без снимка — единый дефолт 1.2.
            self::assertSame($piece->getPieceKind() === 'character' ? 72 : 77, $piece->getHeight());
            self::assertSame(32, $piece->getRadius());
            self::assertSame(16, $piece->getClearanceRadius());
            self::assertSame('ellipse', $piece->getBase()['shape'] ?? null);
            self::assertSame(64, $piece->getBase()['width'] ?? null);
            self::assertSame(64, $piece->getBase()['depth'] ?? null);
        }
    }

    /**
     * Повторный ростер обновляет устаревшую геометрию, не трогая позицию.
     *
     * @return void
     */
    public function testRosterRefreshesExistingGeometry(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, $this->ownerUserId, 'Hero');
        $locator = $this->gameApplication()->getLocator();
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $roster = $this->factory()->createRoster($locator);
        $pieces = $roster->setRoster($this->actor(), $sceneId, 2, [
            ['kind' => 'character', 'id' => $characterId],
        ]);
        $pieceId = $pieces[0]->getId();
        $this->gateway()->open(GamePieceTable::class)->records()->update($pieceId, [
            'height' => null,
            'radius' => 32,
            'base' => null,
        ]);

        $pieces = $roster->setRoster($this->actor(), $sceneId, 3, [
            ['kind' => 'character', 'id' => $characterId],
        ]);

        self::assertSame(72, $pieces[0]->getHeight());
        self::assertSame(32, $pieces[0]->getRadius());
        self::assertSame(64, $pieces[0]->getBase()['width'] ?? null);
        self::assertSame($pieceId, $pieces[0]->getId());
    }

    /**
     * Во время сцены ведущий добавляет и снимает участников.
     *
     * @return void
     */
    public function testRosterChangesDuringActiveScene(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, $this->ownerUserId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $state = $this->factory()->createState($locator);
        $roster = $this->factory()->createRoster($locator);

        $state->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $roster->setRoster($this->actor(), $sceneId, 2, [['kind' => 'character', 'id' => $characterId]]);
        $state->setPhase($this->actor(), $sceneId, 3, 'active');

        $added = $roster->setRoster($this->actor(), $sceneId, 4, [
            ['kind' => 'character', 'id' => $characterId],
            ['kind' => 'npc', 'id' => $npcId],
        ]);
        self::assertCount(2, $added);
        self::assertSame(5, $this->stateVersion($sceneId));

        $removed = $roster->setRoster($this->actor(), $sceneId, 5, [
            ['kind' => 'character', 'id' => $characterId],
        ]);
        self::assertCount(1, $removed);
        self::assertSame(6, $this->stateVersion($sceneId));
    }

    /**
     * Состав отвергает дубли, неактивных персонажей и чужих NPC.
     *
     * @return void
     */
    public function testRosterRejectsInvalidEntries(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $raster = $this->factory()->createRoster($this->gameApplication()->getLocator());
        $characterId = $this->admit($world->getId(), $gameId, $this->ownerUserId, 'Hero');
        $draftId = $this->submitOnly($world->getId(), $gameId, $this->ownerUserId, 'Draft');
        $npcId = $this->addNpc($gameId, 'Guard');
        $otherGameId = $this->createGame($world->getId());
        $foreignNpcId = $this->addNpc($otherGameId, 'Stranger');

        $this->assertInvalid(fn () => $raster->setRoster($this->actor(), $sceneId, 1, [
            ['kind' => 'character', 'id' => $characterId],
            ['kind' => 'character', 'id' => $characterId],
        ]));
        $this->assertInvalid(fn () => $raster->setRoster($this->actor(), $sceneId, 1, [
            ['kind' => 'character', 'id' => $draftId],
        ]));
        $this->assertInvalid(fn () => $raster->setRoster($this->actor(), $sceneId, 1, [
            ['kind' => 'npc', 'id' => $foreignNpcId],
        ]));
        $this->assertInvalid(fn () => $raster->setRoster($this->actor(), $sceneId, 1, [
            ['kind' => 'npc', 'id' => $npcId],
            ['kind' => 'npc', 'id' => $npcId],
        ]));
        self::assertSame(1, $this->stateVersion($sceneId));
    }

    /**
     * Игрок двигает свою фигуру, ведущий — любую; CAS по версии фигуры.
     *
     * @return void
     */
    public function testPlayerMovesOwnCharacter(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $playerId = $this->player('player');
        $otherId = $this->player('other');
        $ownCharacterId = $this->admit($world->getId(), $gameId, $playerId, 'Mine');
        $foreignCharacterId = $this->admit($world->getId(), $gameId, $otherId, 'Theirs');
        $npcId = $this->addNpc($gameId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $this->addDeployZone($boardId, ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480]);
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $pieces = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            2,
            [
                ['kind' => 'character', 'id' => $ownCharacterId],
                ['kind' => 'character', 'id' => $foreignCharacterId],
                ['kind' => 'npc', 'id' => $npcId],
            ],
        );
        $ownPiece = $pieces[0];
        $foreignPiece = $pieces[1];
        $npcPiece = $pieces[2];
        $mover = $this->factory()->createPieces($locator);
        $player = new RequestActor($playerId, [], false);

        $moved = $mover->movePiece($player, $ownPiece->getId(), 1, $boardId, 100, 120, 90);
        self::assertTrue($moved->isPlaced());
        self::assertSame([$boardId, 100, 120, 90], [
            $moved->getBoardId(),
            $moved->getX(),
            $moved->getY(),
            $moved->getFacing(),
        ]);
        self::assertSame(2, $moved->getVersion());
        self::assertSame(3, $this->stateVersion($sceneId));

        $this->assertConflict(fn () => $mover->movePiece(
            $player,
            $ownPiece->getId(),
            1,
            $boardId,
            100,
            120,
        ));
        $this->assertDenied(fn () => $mover->movePiece(
            $player,
            $foreignPiece->getId(),
            1,
            $boardId,
            10,
            10,
        ));
        $this->assertDenied(fn () => $mover->movePiece(
            $player,
            $npcPiece->getId(),
            1,
            $boardId,
            10,
            10,
        ));
    }

    /**
     * Объектами управляют по control_mode, в draft — только ведущий.
     *
     * @return void
     */
    public function testObjectControlModesAndDraftLock(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $playerId = $this->player('cart');
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $this->addDeployZone($boardId, ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480]);
        $pieces = $this->factory()->createPieces($locator);
        $masterObject = $pieces->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Lever');
        $usersObject = $pieces->addPiece($this->actor(), $sceneId, 2, 'object', null, 'Cart');
        $anyoneObject = $pieces->addPiece($this->actor(), $sceneId, 3, 'decor', null, 'Banner');
        $records = $this->gateway()->open(GamePieceTable::class)->records();
        $records->update($usersObject->getId(), [
            'control_mode' => 'users',
            'control_user_ids' => [$playerId],
        ]);
        $records->update($anyoneObject->getId(), ['control_mode' => 'anyone']);
        $player = new RequestActor($playerId, [], false);

        $this->assertDenied(fn () => $pieces->movePiece(
            $player,
            $anyoneObject->getId(),
            1,
            $boardId,
            20,
            20,
        ));

        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 4, 'preparing');

        self::assertSame(2, $pieces->movePiece(
            $player,
            $usersObject->getId(),
            1,
            $boardId,
            100,
            100,
        )->getVersion());
        self::assertSame(2, $pieces->movePiece(
            $player,
            $anyoneObject->getId(),
            1,
            $boardId,
            200,
            200,
        )->getVersion());
        $this->assertDenied(fn () => $pieces->movePiece(
            $player,
            $masterObject->getId(),
            1,
            $boardId,
            10,
            10,
        ));
        self::assertTrue($pieces->setVisibility($player, $usersObject->getId(), 2, true)->isHidden());
        $this->assertDenied(fn () => $pieces->setVisibility(
            $player,
            $masterObject->getId(),
            1,
            true,
        ));
    }

    /**
     * В preparing игрок ставит фигуру только внутрь зоны, ведущий — свободно.
     *
     * @return void
     */
    public function testPlayerDeploysInsideZoneOnly(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $playerId = $this->player('deployer');
        $characterId = $this->admit($world->getId(), $gameId, $playerId, 'Scout');
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $this->addDeployZone($boardId, ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 200, 'h' => 200]);
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $piece = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            2,
            [['kind' => 'character', 'id' => $characterId]],
        )[0];
        $mover = $this->factory()->createPieces($locator);
        $player = new RequestActor($playerId, [], false);

        self::assertSame(2, $mover->movePiece($player, $piece->getId(), 1, $boardId, 100, 100)->getVersion());
        $this->assertInvalid(fn () => $mover->movePiece($player, $piece->getId(), 2, $boardId, 300, 300));
        $this->assertInvalid(fn () => $mover->movePiece($player, $piece->getId(), 2, $boardId, 190, 100));

        self::assertSame(3, $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            2,
            $boardId,
            400,
            400,
        )->getVersion());
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 3, 'active');

        $free = $mover->movePiece($player, $piece->getId(), 3, $boardId, 300, 300);
        self::assertSame([$boardId, 300, 300], [$free->getBoardId(), $free->getX(), $free->getY()]);
    }

    /**
     * Препятствия и закрытые проёмы блокируют, открытые и лестница — нет.
     *
     * @return void
     */
    public function testObstaclesBlockPlacementUnlessAllowed(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $this->addElement($boardId, 'obstacle', ['type' => 'rect', 'x' => 200, 'y' => 200, 'w' => 100, 'h' => 100]);
        $this->addElement($boardId, 'opening', ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100], [
            'kind' => 'door',
            'state' => 'closed',
        ]);
        $this->addElement($boardId, 'opening', ['type' => 'rect', 'x' => 400, 'y' => 0, 'w' => 100, 'h' => 100], [
            'kind' => 'door',
            'state' => 'open',
        ]);
        $this->addElement($boardId, 'opening', ['type' => 'rect', 'x' => 0, 'y' => 300, 'w' => 100, 'h' => 100], [
            'kind' => 'stairs',
            'state' => 'closed',
        ]);
        $mover = $this->factory()->createPieces($locator);
        $piece = $mover->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Cart');

        $this->assertInvalid(fn () => $mover->movePiece($this->actor(), $piece->getId(), 1, $boardId, 250, 250));
        $this->assertInvalid(fn () => $mover->movePiece($this->actor(), $piece->getId(), 1, $boardId, 50, 50));
        self::assertSame(2, $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            1,
            $boardId,
            450,
            50,
        )->getVersion());
        self::assertSame(3, $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            2,
            $boardId,
            50,
            350,
        )->getVersion());

        $this->gateway()->open(GameSceneTable::class)->records()->update(
            $sceneId,
            ['allow_blocked_placement' => true],
        );
        self::assertSame(4, $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            3,
            $boardId,
            250,
            250,
        )->getVersion());
    }

    /**
     * Чужая размещённая фигура блокирует точку, скрытая — тоже.
     *
     * @return void
     */
    public function testPieceFootprintsBlockPlacement(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $mover = $this->factory()->createPieces($locator);
        $first = $mover->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Barrel');
        $second = $mover->addPiece($this->actor(), $sceneId, 2, 'object', null, 'Crate');

        $mover->movePiece($this->actor(), $first->getId(), 1, $boardId, 100, 100);
        $this->assertInvalid(fn () => $mover->movePiece(
            $this->actor(),
            $second->getId(),
            1,
            $boardId,
            150,
            100,
        ));

        $mover->setVisibility($this->actor(), $first->getId(), 2, true);
        $this->assertInvalid(fn () => $mover->movePiece(
            $this->actor(),
            $second->getId(),
            1,
            $boardId,
            120,
            100,
        ));
        self::assertSame(2, $mover->movePiece(
            $this->actor(),
            $second->getId(),
            1,
            $boardId,
            200,
            100,
        )->getVersion());
    }

    /**
     * Круг фигуры обязан целиком помещаться в поле.
     *
     * @return void
     */
    public function testCircleMustFitInsideBoard(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $mover = $this->factory()->createPieces($locator);
        $piece = $mover->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Statue');

        $this->assertInvalid(fn () => $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            1,
            $boardId,
            10,
            10,
        ));
        self::assertSame(2, $mover->movePiece(
            $this->actor(),
            $piece->getId(),
            1,
            $boardId,
            32,
            32,
        )->getVersion());
    }

    /**
     * Скрытую фигуру получают ведущий и владелец.
     *
     * @return void
     */
    public function testHiddenPieceIsVisibleToMasterAndOwner(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $firstId = $this->player('first');
        $secondId = $this->player('second');
        $firstCharacterId = $this->admit($world->getId(), $gameId, $firstId, 'Scout');
        $secondCharacterId = $this->admit($world->getId(), $gameId, $secondId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $pieces = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            2,
            [
                ['kind' => 'character', 'id' => $firstCharacterId],
                ['kind' => 'character', 'id' => $secondCharacterId],
            ],
        );
        $piecesService = $this->factory()->createPieces($locator);
        $first = new RequestActor($firstId, [], false);
        $second = new RequestActor($secondId, [], false);
        $hiddenPieceId = $pieces[0]->getId();

        $piecesService->setVisibility($first, $hiddenPieceId, 1, true);

        self::assertSame(
            [$hiddenPieceId, $pieces[1]->getId()],
            $this->visibleIds($piecesService->visiblePieces($first, $sceneId)),
        );
        self::assertSame(
            [$pieces[1]->getId()],
            $this->visibleIds($piecesService->visiblePieces($second, $sceneId)),
        );
        self::assertCount(2, $piecesService->visiblePieces($this->actor(), $sceneId));
    }

    /**
     * Фазы идут по цепочке, устаревшая версия состояния конфликтует.
     *
     * @return void
     */
    public function testPhasesFollowTheChain(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $locator = $this->gameApplication()->getLocator();
        $state = $this->factory()->createState($locator);

        self::assertSame(2, $state->setPhase($this->actor(), $sceneId, 1, 'preparing')->getStateVersion());
        self::assertSame('preparing', $this->sceneStatus($sceneId));
        $this->assertConflict(fn () => $state->setPhase($this->actor(), $sceneId, 1, 'draft'));
        self::assertSame(3, $state->setPhase($this->actor(), $sceneId, 2, 'draft')->getStateVersion());
        self::assertSame(4, $state->setPhase($this->actor(), $sceneId, 3, 'preparing')->getStateVersion());
        self::assertSame(5, $state->setPhase($this->actor(), $sceneId, 4, 'active')->getStateVersion());
        self::assertSame(6, $state->setPhase($this->actor(), $sceneId, 5, 'finished')->getStateVersion());

        $restarted = $state->setPhase($this->actor(), $sceneId, 6, 'preparing');
        self::assertSame(7, $restarted->getStateVersion());
        self::assertSame('preparing', $restarted->getStatus());
        $this->assertDenied(fn () => $state->setPhase(new RequestActor($this->player('nobody'), [], false), $sceneId, 6, 'draft'));
        $banner = $this->factory()->createPieces($locator)->addPiece(
            $this->actor(),
            $sceneId,
            7,
            'decor',
            null,
            'Banner',
        );
        self::assertSame('Banner', $banner->getLabel());
    }

    /**
     * Фигура переносится между полями сцены; зона проверяется на целевом поле.
     *
     * @return void
     */
    public function testPieceMovesBetweenSceneBoards(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $groundBoardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->addSceneBoard($sceneId, 'Upper');
        $locator = $this->gameApplication()->getLocator();
        $pieces = $this->factory()->createPieces($locator);
        $object = $pieces->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Cart');

        $onGround = $pieces->movePiece($this->actor(), $object->getId(), 1, $groundBoardId, 100, 100);
        $onUpper = $pieces->movePiece($this->actor(), $object->getId(), 2, $upperBoardId, 200, 200);
        self::assertSame([$groundBoardId, 100, 100], [
            $onGround->getBoardId(),
            $onGround->getX(),
            $onGround->getY(),
        ]);
        self::assertSame([$upperBoardId, 200, 200], [
            $onUpper->getBoardId(),
            $onUpper->getX(),
            $onUpper->getY(),
        ]);

        $playerId = $this->player('walker');
        $characterId = $this->admit($world->getId(), $gameId, $playerId, 'Walker');
        $this->addDeployZone($groundBoardId, ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480]);
        $this->factory()->createState($locator)->setPhase($this->actor(), $sceneId, 2, 'preparing');
        $roster = $this->factory()->createRoster($locator)->setRoster(
            $this->actor(),
            $sceneId,
            3,
            [['kind' => 'character', 'id' => $characterId]],
        );
        $character = array_values(array_filter(
            $roster,
            static fn (GamePieceRecord $piece): bool => $piece->getPieceKind() === 'character',
        ))[0];
        $player = new RequestActor($playerId, [], false);

        $this->assertInvalid(fn () => $pieces->movePiece($player, $character->getId(), 1, $upperBoardId, 100, 100));
        $this->addDeployZone($upperBoardId, ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480]);
        $crossed = $pieces->movePiece($player, $character->getId(), 1, $upperBoardId, 100, 100);
        self::assertSame([$upperBoardId, 100, 100], [$crossed->getBoardId(), $crossed->getX(), $crossed->getY()]);
    }

    /**
     * Мебель блокирует пол, но не проходимую крышу над ним.
     *
     * @return void
     */
    public function testPieceCanStandOnWalkableRoof(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $boardId = $this->sceneBoard($sceneId);
        $this->addElement($boardId, 'support', [
            'type' => 'rect',
            'x' => 0,
            'y' => 0,
            'w' => 640,
            'h' => 480,
        ], ['kind' => 'roof', 'walkable' => true, 'elevation' => 128, 'height' => 16]);
        $this->addElement($boardId, 'obstacle', [
            'type' => 'rect',
            'x' => 200,
            'y' => 200,
            'w' => 200,
            'h' => 200,
        ], ['blocksMovement' => true, 'height' => 120]);
        $locator = $this->gameApplication()->getLocator();
        $pieces = $this->factory()->createPieces($locator);
        $object = $pieces->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Cart');

        $this->assertInvalid(fn () => $pieces->movePiece($this->actor(), $object->getId(), 1, $boardId, 300, 300, null, 0));
        $roof = $pieces->movePiece($this->actor(), $object->getId(), 1, $boardId, 300, 300, null, 1);
        self::assertSame([1, 300, 300], [$roof->getSurfaceLevel(), $roof->getX(), $roof->getY()]);
        $this->assertInvalid(fn () => $pieces->movePiece($this->actor(), $object->getId(), 2, $boardId, 300, 300, null, 2));
    }

    /**
     * Стол блокирует пол, но на его верхушку можно встать.
     *
     * @return void
     */
    public function testPieceCanStandOnTableTop(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $boardId = $this->sceneBoard($sceneId);
        $this->addElement($boardId, 'obstacle', [
            'type' => 'rect',
            'x' => 200,
            'y' => 200,
            'w' => 200,
            'h' => 200,
        ], ['kind' => 'table', 'blocksMovement' => true, 'height' => 51]);
        $locator = $this->gameApplication()->getLocator();
        $pieces = $this->factory()->createPieces($locator);
        $object = $pieces->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Cart');

        $this->assertInvalid(fn () => $pieces->movePiece($this->actor(), $object->getId(), 1, $boardId, 300, 300, null, 0));
        $onTable = $pieces->movePiece($this->actor(), $object->getId(), 1, $boardId, 300, 300, null, 1);
        self::assertSame([1, 300, 300], [$onTable->getSurfaceLevel(), $onTable->getX(), $onTable->getY()]);
    }

    /**
     * Добавление и удаление фигуры двигают версию состояния.
     *
     * @return void
     */
    public function testAddAndRemovePieceBumpStateVersion(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $npcId = $this->addNpc($gameId, 'Guard');
        $pieces = $this->factory()->createPieces($locator);

        $object = $pieces->addPiece($this->actor(), $sceneId, 1, 'object', null, 'Cart');
        self::assertSame('Cart', $object->getLabel());
        self::assertFalse($object->isPlaced());
        self::assertSame(2, $this->stateVersion($sceneId));

        $npc = $pieces->addPiece($this->actor(), $sceneId, 2, 'npc', $npcId, '');
        self::assertSame('Guard', $npc->getLabel());
        self::assertSame(3, $this->stateVersion($sceneId));
        $this->assertInvalid(fn () => $pieces->addPiece($this->actor(), $sceneId, 3, 'npc', $npcId, ''));

        $this->assertInvalid(fn () => $pieces->movePiece(
            $this->actor(),
            $object->getId(),
            1,
            $boardId + 1000,
            10,
            10,
        ));

        $pieces->removePiece($this->actor(), $object->getId(), 3);
        self::assertSame(4, $this->stateVersion($sceneId));
        $this->assertConflict(fn () => $pieces->removePiece($this->actor(), $npc->getId(), 3));
    }

    /**
     * Туман скрывает чужие фигуры без чувств, но владелец видит свою.
     *
     * @return void
     */
    public function testFogHidesUnseenPiecesAndKeepsOwn(): void
    {
        $world = $this->addWorldWithRevision('scene');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $playerId = $this->player('fog');
        $ownCharacterId = $this->admit($world->getId(), $gameId, $playerId, 'Scout');
        $npcId = $this->addNpc($gameId, 'Guard');
        $locator = $this->gameApplication()->getLocator();
        $boardId = $this->sceneBoard($sceneId);
        $state = $this->factory()->createState($locator);
        $state->setPhase($this->actor(), $sceneId, 1, 'preparing');
        $this->factory()->createPolicy($locator)->set($this->actor(), $sceneId, 2, 'assisted');
        $pieces = $this->factory()->createRoster($locator)->setRoster($this->actor(), $sceneId, 3, [
            ['kind' => 'character', 'id' => $ownCharacterId],
            ['kind' => 'npc', 'id' => $npcId],
        ]);
        $mover = $this->factory()->createPieces($locator);
        $mover->movePiece($this->actor(), $pieces[0]->getId(), 1, $boardId, 100, 100);
        $mover->movePiece($this->actor(), $pieces[1]->getId(), 1, $boardId, 300, 100);
        $scene = $this->factory()->createDetail($locator)->load($this->actor(), $sceneId)->getScene();
        $updated = $this->factory()->createFogSettings($locator)->setOptions(
            $this->actor(),
            $sceneId,
            $scene->getStateVersion(),
            true,
            true,
        );
        self::assertTrue($updated->isFogEnabled());

        $player = new RequestActor($playerId, [], false);
        $viewer = $this->factory()->createFogViewer($locator);
        $fog = $viewer->state($player, $updated);
        self::assertTrue($fog['enabled']);
        self::assertFalse($fog['isMaster']);
        self::assertCount(1, $fog['boards']);
        self::assertSame(16, $fog['boards'][0]['cell']);
        self::assertSame(40, $fog['boards'][0]['width']);
        self::assertSame(30, $fog['boards'][0]['height']);

        $visible = $viewer->visiblePieceIds($player, $updated);
        self::assertIsArray($visible);
        self::assertArrayHasKey($pieces[0]->getId(), $visible);
        self::assertArrayNotHasKey($pieces[1]->getId(), $visible);

        $masterFog = $viewer->state($this->actor, $updated);
        self::assertTrue($masterFog['isMaster']);
        self::assertNotEmpty($masterFog['boards']);
        self::assertContains($pieces[1]->getId(), $masterFog['visiblePieceIds']);
        self::assertNotContains($pieces[0]->getId(), $masterFog['visiblePieceIds']);
    }

    /**
     * Персонаж без approve остаётся неактивным.
     *
     * @param int $spaceId Мир.
     * @param int $gameId Игра.
     * @param int $ownerUserId Владелец.
     * @param string $name Имя.
     *
     * @return int Id персонажа.
     */
    private function submitOnly(int $spaceId, int $gameId, int $ownerUserId, string $name): int
    {
        $characterId = $this->createCharacter($spaceId, $ownerUserId, $name);
        $this->membershipFacade()->submit($gameId, $characterId, $ownerUserId);

        return $characterId;
    }

    /**
     * Допущенный персонаж игры.
     *
     * @param int $spaceId Мир.
     * @param int $gameId Игра.
     * @param int $ownerUserId Владелец.
     * @param string $name Имя.
     *
     * @return int Id персонажа Character (не строки игры).
     */
    private function admit(int $spaceId, int $gameId, int $ownerUserId, string $name): int
    {
        $characterId = $this->createCharacter($spaceId, $ownerUserId, $name);
        $this->membershipFacade()->submit($gameId, $characterId, $ownerUserId);
        $this->membershipFacade()->approve($gameId, $characterId, 1, 1);

        return $characterId;
    }

    /**
     * Персонаж мира.
     *
     * @param int $spaceId Мир.
     * @param int $ownerUserId Владелец.
     * @param string $name Имя.
     *
     * @return int Id.
     */
    private function createCharacter(int $spaceId, int $ownerUserId, string $name): int
    {
        return $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $ownerUserId,
            'spaceId' => $spaceId,
            'rulesRevision' => 1,
            'name' => $name,
            'choices' => [],
            'sheet' => [],
            'visibilityFields' => [],
            'active' => true,
        ]));
    }

    /**
     * Учётка игрока.
     *
     * @param string $login Логин.
     *
     * @return int Id.
     */
    private function player(string $login): int
    {
        return $this->gameUserAccounts()->addFromInput([
            'login' => $login . '-' . $this->ownerUserId,
            'name' => ucfirst($login),
        ]);
    }

    /**
     * NPC игры.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int Id.
     */
    private function addNpc(int $gameId, string $name): int
    {
        $npc = (new GameNpcRepository($this->gateway()))->add(
            $gameId,
            $name,
            ['name' => $name],
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
        );

        return $npc->getId();
    }

    /**
     * Игра в мире.
     *
     * @param int $spaceId Мир.
     *
     * @return int Id игры.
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
            'rulesRevision' => 1,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Сцена из локации и её поле.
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
     * Элемент сцены.
     *
     * @param int $boardId Поле.
     * @param string $kind Тип.
     * @param array<string, mixed> $shape Геометрия.
     * @param array<string, mixed> $props Свойства.
     *
     * @return void
     */
    private function addElement(int $boardId, string $kind, array $shape, array $props = []): void
    {
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => $kind,
            'shape' => $shape,
            'props' => $props,
            'sort_order' => 0,
        ]);
    }

    /**
     * Зона развёртывания на поле.
     *
     * @param int $boardId Поле.
     * @param array<string, mixed> $shape Геометрия.
     *
     * @return void
     */
    private function addDeployZone(int $boardId, array $shape): void
    {
        $this->addElement($boardId, 'deploy_zone', $shape, ['label' => 'Deploy']);
    }

    /**
     * Дополнительное поле сцены.
     *
     * @param int $sceneId Сцена.
     * @param string $name Имя.
     *
     * @return int Id поля.
     */
    private function addSceneBoard(int $sceneId, string $name): int
    {
        return $this->gateway()->open(GameSceneBoardTable::class)->records()->add([
            'scene_id' => $sceneId,
            'name' => $name,
            'sort_order' => 1,
            'bound_width' => 640,
            'bound_height' => 480,
            'occupancy_cell' => 16,
            'z_quantum' => 16,
            'grid_step' => 32,
        ]);
    }

    /**
     * Первое поле сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return int Id.
     */
    private function sceneBoard(int $sceneId): int
    {
        return $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $sceneId)
            ->getBoards()[0]
            ->getId();
    }

    /**
     * Версия состояния сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return int Версия.
     */
    private function stateVersion(int $sceneId): int
    {
        return $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $sceneId)
            ->getScene()
            ->getStateVersion();
    }

    /**
     * Фаза сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return string Фаза.
     */
    private function sceneStatus(int $sceneId): string
    {
        return $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $sceneId)
            ->getScene()
            ->getStatus();
    }

    /**
     * Id фигур.
     *
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     *
     * @return array<int, int> Id.
     */
    private function visibleIds(array $pieces): array
    {
        return array_map(static fn (GamePieceRecord $piece): int => $piece->getId(), $pieces);
    }

    /**
     * Ожидает недопустимый вход.
     *
     * @param callable $operation Операция.
     *
     * @return void
     */
    private function assertInvalid(callable $operation): void
    {
        try {
            $operation();
            self::fail('Operation must be invalid');
        } catch (GameInvalidException $exception) {
            self::assertSame('GAME_INVALID', $exception->getErrorCode());
        }
    }

    /**
     * Ожидает конфликт версий.
     *
     * @param callable $operation Операция.
     *
     * @return void
     */
    private function assertConflict(callable $operation): void
    {
        try {
            $operation();
            self::fail('Operation must conflict');
        } catch (GameSceneConflictException $exception) {
            self::assertSame('GAME_CONFLICT', $exception->getErrorCode());
        }
    }

    /**
     * Ожидает отказ прав.
     *
     * @param callable $operation Операция.
     *
     * @return void
     */
    private function assertDenied(callable $operation): void
    {
        try {
            $operation();
            self::fail('Operation must be denied');
        } catch (ActionException $exception) {
            self::assertSame('AUTH_DENIED', $exception->getErrorCode());
        }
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
     * Актор-владелец.
     *
     * @return RequestActor Актор.
     */
    private function actor(): RequestActor
    {
        self::assertInstanceOf(RequestActor::class, $this->actor);

        return $this->actor;
    }
}
