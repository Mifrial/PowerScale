<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Messages\Chat\Table\ChatMessageTable;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneBoardRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneElementRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneEnclosureRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Game\Service\GameMovementSectors;
use Mifrial\Roleplay\Game\Service\GameScenePieces;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Game\Service\GameSpellAreaGeometry;
use Mifrial\Roleplay\Game\Service\GameSpellAreaSize;
use Mifrial\Roleplay\Game\Service\GameSpellCastDistance;
use Mifrial\Roleplay\Game\Service\GameSpellFalloff;
use Mifrial\Roleplay\Game\Service\GameSpellSceneArea;
use Mifrial\Roleplay\Game\Service\GameSpellSceneBurst;
use Mifrial\Roleplay\Game\Service\GameSpellSceneDistance;
use Mifrial\Roleplay\Game\Service\GameStrikeLineOfSight;
use Mifrial\Roleplay\Game\Service\GameStrikeSceneConditions;
use Mifrial\Roleplay\Game\Service\GameStrikeSceneGeometry;
use Mifrial\Roleplay\Game\Table\GameBattleTable;
use Mifrial\Roleplay\Game\Table\GamePieceTable;
use Mifrial\Roleplay\Game\Table\GameSceneBoardTable;
use Mifrial\Roleplay\Game\Table\GameSceneElementTable;
use Mifrial\Roleplay\Game\Table\GameSceneEnclosureTable;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellDamage;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use Mifrial\Roleplay\Scene\Service\SceneUnits;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * Связь боя со сценой: фазы, состав и позиции.
 */
final class GameBattleSceneMysqlTest extends TestCase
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
     * Старт боя привязывает `preparing`-сцену, активирует её и создаёт фигуры.
     *
     * @return void
     */
    public function testStartBattleLinksSceneAndCreatesPieces(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $beforeVersion = $this->stateVersion($sceneId);

        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'scene-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);

        self::assertTrue($battle['success']);
        self::assertSame($sceneId, $battle['data']['sceneId']);
        self::assertSame('active', $this->sceneStatus($sceneId));
        self::assertSame($sceneId, $this->battle($battle['data']['battleId'])->getSceneId());
        self::assertGreaterThan($beforeVersion, $this->stateVersion($sceneId));

        $pieces = $this->pieceMap($sceneId);
        self::assertCount(2, $pieces);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        self::assertArrayHasKey('character:' . $actorId, $pieces);
        self::assertArrayHasKey('npc:' . $npcId, $pieces);
        self::assertSame(72, $pieces['character:' . $actorId]->getHeight());
        self::assertSame(77, $pieces['npc:' . $npcId]->getHeight());
        self::assertSame('Guard', $pieces['npc:' . $npcId]->getLabel());
        self::assertSame('master', $pieces['npc:' . $npcId]->getControlMode());
    }

    /**
     * Старт боя восстанавливает пул хода всем участникам по спеке.
     *
     * @return void
     */
    public function testStartBattleRefillsActionPoints(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero', null, 1);
        $this->startSession($gameId);
        self::assertSame(1, $this->actionPointsOf($characterId));

        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'refill-start',
            'participants' => [['type' => 'character', 'id' => $characterId]],
        ]);

        self::assertTrue($battle['success']);
        self::assertSame(4, $this->actionPointsOf($characterId));
    }

    /**
     * Конец боя завершает связанную сцену, но не гасит сессию.
     *
     * @return void
     */
    public function testEndBattleFinishesLinkedScene(): void
    {
        [$gameId, $battleId, $sceneId] = $this->sceneBattle('end-finishes-scene');
        $beforeVersion = $this->stateVersion($sceneId);

        $ended = $this->dispatch('game.endBattle', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'end-finishes-scene',
            'expectedVersion' => 1,
        ]);

        self::assertTrue($ended['success']);
        self::assertSame('finished', $this->sceneStatus($sceneId));
        self::assertGreaterThan($beforeVersion, $this->stateVersion($sceneId));
        self::assertNull($this->battleRepository()->find($battleId));
        self::assertTrue($this->dispatch('game.get', ['id' => $gameId])['data']['sessionRunning']);
    }

    /**
     * Остановка сессии завершает сцену её боя.
     *
     * @return void
     */
    public function testStopSessionFinishesLinkedScene(): void
    {
        [$gameId, $battleId, $sceneId] = $this->sceneBattle('stop-finishes-scene');

        $stopped = $this->dispatch('game.stopSession', ['gameId' => $gameId]);

        self::assertTrue($stopped['success']);
        self::assertSame('finished', $this->sceneStatus($sceneId));
        self::assertNull($this->battleRepository()->find($battleId));
    }

    /**
     * Дистанция удара по сцене считается край-край по фигурам.
     *
     * @return void
     */
    public function testStrikeSceneDistanceCountsPieces(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('distance');
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 300);
        $service = $this->sceneConditions();

        $resolution = $service->resolve(
            $service->prepare($gameId, $battleId),
            ['type' => 'character', 'id' => $characterId],
            ['type' => 'npc', 'id' => $npcId],
        );

        self::assertNull($resolution['reason']);
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 219, 'size' => -6]]],
            $resolution['distance'],
        );
    }

    /**
     * Серверная дистанция заменяет клиентскую и не попадает в строку как флаг.
     *
     * @return void
     */
    public function testStrikeSceneDistanceReplacesClientValue(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('replace');
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 300);
        $service = $this->sceneConditions();

        $parsed = $service->apply(
            $this->sceneStrikeParsed($characterId, $npcId),
            $service->prepare($gameId, $battleId),
            false,
        );
        $strike = $parsed['context']['strikes'][0];

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 219, 'size' => -6]]],
            $strike['conditions']['distance'],
        );
        self::assertArrayNotHasKey('distanceOverride', $strike);
    }

    /**
     * Игрок не обходит сцену даже с флагом ручной дистанции.
     *
     * @return void
     */
    public function testStrikeSceneDistanceIgnoresPlayerOverride(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('player-override');
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 300);
        $service = $this->sceneConditions();

        $parsed = $service->apply(
            $this->sceneStrikeParsed($characterId, $npcId, true),
            $service->prepare($gameId, $battleId),
            false,
        );

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 219, 'size' => -6]]],
            $parsed['context']['strikes'][0]['conditions']['distance'],
        );
    }

    /**
     * Ведущий оставляет ручную дистанцию.
     *
     * @return void
     */
    public function testStrikeSceneDistanceKeepsMasterOverride(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('master-override');
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 300);
        $service = $this->sceneConditions();

        $parsed = $service->apply(
            $this->sceneStrikeParsed($characterId, $npcId, true),
            $service->prepare($gameId, $battleId),
            true,
        );
        $strike = $parsed['context']['strikes'][0];

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
            $strike['conditions']['distance'],
        );
        self::assertArrayNotHasKey('distanceOverride', $strike);
    }

    /**
     * Разные корни без парного проёма — отказ, а не «примерно ноль».
     *
     * @return void
     */
    public function testStrikeSceneDistanceRefusesUnlinkedRoots(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('boards');
        $boardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->addSceneBoard($sceneId, 'Upper', 1);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $upperBoardId, 300, 300);
        $service = $this->sceneConditions();
        $context = $service->prepare($gameId, $battleId);

        self::assertSame(
            'no_portal_path',
            $service->resolve($context, ['type' => 'character', 'id' => $characterId], ['type' => 'npc', 'id' => $npcId])['reason'],
        );
        $this->expectException(GameInvalidException::class);
        $service->apply($this->sceneStrikeParsed($characterId, $npcId), $context, false);
    }

    /**
     * Общий корень: прямой отрезок в мире корня, а не путь по лестнице.
     *
     * @return void
     */
    public function testStrikeSceneDistanceSharedRootUsesDirectSegment(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('shared-root');
        $boardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->addSceneBoard($sceneId, 'Upper', 1);
        $this->addSceneEnclosure($sceneId, $boardId, $upperBoardId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $upperBoardId, 500, 100);
        $service = $this->sceneConditions();

        $resolution = $service->resolve(
            $service->prepare($gameId, $battleId),
            ['type' => 'character', 'id' => $characterId],
            ['type' => 'npc', 'id' => $npcId],
        );

        self::assertNull($resolution['reason']);
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 47, 'size' => -5]]],
            $resolution['distance'],
        );
    }

    /**
     * Разные корни: сумма «до входа + от выхода» через парный проём.
     *
     * @return void
     */
    public function testStrikeSceneDistanceAcrossRootsUsesPortalSum(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('portal-sum');
        $boardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->addSceneBoard($sceneId, 'Upper', 1);
        $this->addOpening($boardId, ['type' => 'rect', 'x' => 340, 'y' => 80, 'w' => 60, 'h' => 40], $upperBoardId);
        $this->addOpening($upperBoardId, ['type' => 'rect', 'x' => 300, 'y' => 100, 'w' => 60, 'h' => 40], $boardId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $upperBoardId, 100, 100);
        $service = $this->sceneConditions();

        $resolution = $service->resolve(
            $service->prepare($gameId, $battleId),
            ['type' => 'character', 'id' => $characterId],
            ['type' => 'npc', 'id' => $npcId],
        );

        self::assertNull($resolution['reason']);
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 437, 'size' => -6]]],
            $resolution['distance'],
        );
    }

    /**
     * Глухая стена на одном поле блокирует удар.
     *
     * @return void
     */
    public function testStrikeSceneDistanceRefusesWall(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('wall');
        $boardId = $this->sceneBoard($sceneId);
        $this->addWall($boardId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 100);
        $service = $this->sceneConditions();
        $context = $service->prepare($gameId, $battleId);

        self::assertSame(
            'wall_blocked',
            $service->resolve($context, ['type' => 'character', 'id' => $characterId], ['type' => 'npc', 'id' => $npcId])['reason'],
        );
        $this->expectException(GameInvalidException::class);
        $service->apply($this->sceneStrikeParsed($characterId, $npcId), $context, false);
    }

    /**
     * Открытая дверь пропускает удар, закрытая — нет.
     *
     * @return void
     */
    public function testStrikeSceneDistanceDoorState(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('door');
        $boardId = $this->sceneBoard($sceneId);
        $this->addWall($boardId);
        $doorId = $this->addDoor($boardId, 'open');
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 300, 100);
        $service = $this->sceneConditions();
        $context = $service->prepare($gameId, $battleId);

        $open = $service->resolve($context, ['type' => 'character', 'id' => $characterId], ['type' => 'npc', 'id' => $npcId]);
        self::assertNull($open['reason']);
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 17, 'size' => -3]]],
            $open['distance'],
        );

        $this->gateway()->open(GameSceneElementTable::class)->records()->update($doorId, [
            'props' => [
                'kind' => 'door',
                'state' => 'closed',
                'sill' => 0,
                'lintel' => 0,
                'blocksVision' => true,
                'blocksMovement' => true,
            ],
        ]);
        $context = $service->prepare($gameId, $battleId);
        self::assertSame(
            'wall_blocked',
            $service->resolve($context, ['type' => 'character', 'id' => $characterId], ['type' => 'npc', 'id' => $npcId])['reason'],
        );
    }

    /**
     * Плита этажа блокирует удар, колодец лестницы — пропускает.
     *
     * @return void
     */
    public function testStrikeSceneDistanceFloorSlab(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcId] = $this->sceneBattle('slab');
        $boardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->addSceneBoard($sceneId, 'Upper', 1);
        $this->addSceneEnclosureFull($sceneId, $boardId, $upperBoardId, 128);
        $this->addTerrain($upperBoardId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $upperBoardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcId, $boardId, 100, 100);
        $service = $this->sceneConditions();
        $context = $service->prepare($gameId, $battleId);

        self::assertSame(
            'wall_blocked',
            $service->resolve($context, ['type' => 'character', 'id' => $characterId], ['type' => 'npc', 'id' => $npcId])['reason'],
        );

        $this->addStairsHole($upperBoardId);
        $context = $service->prepare($gameId, $battleId);
        $throughHole = $service->resolve(
            $context,
            ['type' => 'character', 'id' => $characterId],
            ['type' => 'npc', 'id' => $npcId],
        );
        self::assertNull($throughHole['reason']);
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 1, 'size' => 0]]],
            $throughHole['distance'],
        );
    }

    /**
     * Бой без сцены оставляет клиентскую дистанцию.
     *
     * @return void
     */
    public function testStrikeSceneDistanceKeepsClientValueWithoutScene(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'no-scene-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $service = $this->sceneConditions();
        $context = $service->prepare($gameId, $started['data']['battleId']);

        self::assertSame('no_scene', $context->getReason());
        $parsed = $service->apply($this->sceneStrikeParsed($characterId, $npcId), $context, false);

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
            $parsed['context']['strikes'][0]['conditions']['distance'],
        );
    }

    /**
     * Дистанция заклинания по сцене заменяет клиентскую.
     *
     * @return void
     */
    public function testSpellSceneDistanceUsesPieces(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(['Guard']);
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 300, 300);
        $this->setScenePolicy($sceneId, 'assisted');
        $body = [
            'battleId' => $battleId,
            'actor' => ['type' => 'character', 'id' => $characterId],
            'target' => ['type' => 'npc', 'id' => $npcIds[0]],
            'distance' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
            'distanceIpari' => 0,
        ];

        $result = $this->spellSceneDistance()->apply($this->game($gameId), $this->battle($battleId), $body);

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 219, 'size' => -6]]],
            $result['distance'],
        );
        self::assertSame(3, $result['distanceIpari']);
    }

    /**
     * Дробная сценная дистанция не теряется до falloff.
     *
     * @return void
     */
    public function testSpellSceneFractionalDistanceAppliesFalloff(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(['Guard']);
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 321, 100);
        $this->setScenePolicy($sceneId, 'assisted');
        $body = [
            'battleId' => $battleId,
            'actor' => ['type' => 'character', 'id' => $characterId],
            'target' => ['type' => 'npc', 'id' => $npcIds[0]],
        ];

        $result = $this->spellSceneDistance()->apply($this->game($gameId), $this->battle($battleId), $body);
        $distance = (new GameSpellCastDistance())->document($result['distance']);
        $amount = (new GameSpellFalloff())->apply(
            new CharacteristicNumber(4, 0),
            new SpellDamage('electricity', 'electromancy', [], 2, 1, new DimensionalNumber(3, -1)),
            $distance,
        );

        self::assertSame(157, $distance->getBase());
        self::assertSame(-6, $distance->getSize());
        self::assertInstanceOf(CharacteristicNumber::class, $amount);
        self::assertSame(-1, $amount->getSize());
    }

    /**
     * Свободная сцена оставляет клиентскую дистанцию заклинания.
     *
     * @return void
     */
    public function testSpellSceneDistanceKeepsClientValueInFreeform(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(['Guard']);
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 300, 300);
        $body = [
            'battleId' => $battleId,
            'actor' => ['type' => 'character', 'id' => $characterId],
            'target' => ['type' => 'npc', 'id' => $npcIds[0]],
            'distance' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 7]],
            'distanceIpari' => 7,
        ];

        $result = $this->spellSceneDistance()->apply($this->game($gameId), $this->battle($battleId), $body);

        self::assertSame(7, $result['distanceIpari']);
        self::assertSame(['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 7]], $result['distance']);
    }

    /**
     * Неразмещённая цель в проверяемой сцене — отказ.
     *
     * @return void
     */
    public function testSpellSceneDistanceRejectsUnplacedTarget(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(['Guard']);
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 100);
        $this->setScenePolicy($sceneId, 'assisted');
        $body = [
            'battleId' => $battleId,
            'actor' => ['type' => 'character', 'id' => $characterId],
            'target' => ['type' => 'npc', 'id' => $npcIds[0]],
        ];

        $this->expectException(GameInvalidException::class);
        $this->spellSceneDistance()->apply($this->game($gameId), $this->battle($battleId), $body);
    }

    /**
     * Конус берёт только цели перед кастером в пределах длины.
     *
     * @return void
     */
    public function testSpellSceneAreaTakesConeTargets(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(
            ['Front', 'Behind', 'Side', 'Far'],
        );
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 300, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 400, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[1], $boardId, 200, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[2], $boardId, 300, 340);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[3], $boardId, 520, 240);
        $this->setScenePolicy($sceneId, 'assisted');
        $context = $this->sceneConditions()->prepare($gameId, $battleId);
        $keys = $this->spellSceneArea()->getTargets(
            $context,
            ['type' => 'character', 'id' => $characterId],
            new DimensionalNumber(2, 0),
            $this->battle($battleId)->getTurnOrder(),
        );

        self::assertSame(['npc:' . $npcIds[0]], $keys);
    }

    /**
     * Направление оси поворачивает конус, но не выпускает его за фронтальную арку.
     *
     * @return void
     */
    public function testSpellSceneAreaAimsConeWithinFrontArc(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(
            ['Front', 'Side', 'Behind'],
        );
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 300, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 398, 257);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[1], $boardId, 317, 338);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[2], $boardId, 200, 240);
        $this->setScenePolicy($sceneId, 'assisted');
        $context = $this->sceneConditions()->prepare($gameId, $battleId);
        $service = $this->spellSceneArea();
        $caster = ['type' => 'character', 'id' => $characterId];
        $turnOrder = $this->battle($battleId)->getTurnOrder();

        $keys = $service->getTargets($context, $caster, new DimensionalNumber(2, 0), $turnOrder, 45);
        self::assertSame(['npc:' . $npcIds[0], 'npc:' . $npcIds[1]], $keys);

        $this->expectException(GameInvalidException::class);
        $this->expectExceptionMessage('Game spell area direction is outside the front arc');
        $service->getTargets($context, $caster, new DimensionalNumber(2, 0), $turnOrder, 46);
    }

    /**
     * Радиус взрыва отклонения берёт всех, кто на сцене в пределах мощи.
     *
     * @return void
     */
    public function testSpellSceneBurstTakesTargetsInRadius(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(
            ['Near', 'Far', 'Side'],
        );
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 300, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 400, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[1], $boardId, 520, 240);
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[2], $boardId, 300, 340);
        $this->setScenePolicy($sceneId, 'assisted');
        $context = $this->sceneConditions()->prepare($gameId, $battleId);
        $service = new GameSpellSceneBurst(
            $this->sceneConditions(),
            new GameSpellCastDistance(),
            new SceneUnits(),
        );

        $targets = $service->targets(
            $context,
            ['type' => 'character', 'id' => $characterId],
            new DimensionalNumber(1, 0),
            $this->battle($battleId)->getTurnOrder(),
        );
        $keys = array_map(static fn (array $target): string => $target['type'] . ':' . $target['id'], $targets);

        self::assertSame('character', $targets[0]['type']);
        self::assertSame($characterId, $targets[0]['id']);
        self::assertSame(0, $targets[0]['distanceIpari']);
        self::assertInstanceOf(DimensionalNumber::class, $targets[0]['distance']);
        self::assertContains('npc:' . $npcIds[0], $keys);
        self::assertContains('npc:' . $npcIds[2], $keys);
        self::assertNotContains('npc:' . $npcIds[1], $keys);
    }

    /**
     * Дробная краевая дистанция за радиусом не попадает во взрыв.
     *
     * @return void
     */
    public function testSpellSceneBurstUsesExactEdgeDistance(): void
    {
        [$gameId, $battleId, $sceneId, $characterId, $npcIds] = $this->sceneBattleWithNpcs(['Inside', 'Outside']);
        $boardId = $this->sceneBoard($sceneId);
        $this->moveScenePiece($sceneId, $this->characterKey($gameId, $characterId), $boardId, 100, 240);
        // 224 единицы до центра минус радиусы 32+32 = 160 = 2.5 ипари при 64.
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[0], $boardId, 324, 240);
        // 313 единиц минус 64 = 249 = 3.89 ипари — за радиусом 3.
        $this->moveScenePiece($sceneId, 'npc:' . $npcIds[1], $boardId, 413, 240);
        $this->setScenePolicy($sceneId, 'assisted');
        $context = $this->sceneConditions()->prepare($gameId, $battleId);
        $service = new GameSpellSceneBurst(
            $this->sceneConditions(),
            new GameSpellCastDistance(),
            new SceneUnits(),
        );

        $targets = $service->targets(
            $context,
            ['type' => 'character', 'id' => $characterId],
            new DimensionalNumber(3, 0),
            $this->battle($battleId)->getTurnOrder(),
        );
        $keys = array_map(static fn (array $target): string => $target['type'] . ':' . $target['id'], $targets);

        self::assertContains('npc:' . $npcIds[0], $keys);
        self::assertNotContains('npc:' . $npcIds[1], $keys);
    }

    /**
     * Набор конуса: игрок — точный, ведущий — подмножество.
     *
     * @return void
     */
    public function testSpellSceneAreaSetRules(): void
    {
        $service = $this->spellSceneArea();
        $expected = ['npc:1', 'npc:2'];

        self::assertTrue($service->isAllowedSet($expected, $expected, false));
        self::assertFalse($service->isAllowedSet(['npc:1'], $expected, false));
        self::assertTrue($service->isAllowedSet(['npc:1'], $expected, true));
        self::assertFalse($service->isAllowedSet(['npc:3'], $expected, true));
        self::assertFalse($service->isAllowedSet([], $expected, true));
    }

    /**
     * Движение активного участника в assisted-сцене пишет фигуру и скорость.
     *
     * @return void
     */
    public function testAssistedMovementMovesActivePiece(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'movement-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'movement-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(1, $result['data']['movement']['traversedDistance']['base']);
        self::assertSame(0, $result['data']['movement']['traversedDistance']['size']);
        self::assertSame(164, $result['data']['movement']['piece']['x']);
        self::assertSame(1, $result['data']['movement']['currentSpeed']['stepsPerActionPoint']);
        self::assertSame(1, $result['data']['spent']);

        $turned = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'movement-turn',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'turn',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'turn' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $result['data']['movement']['piece']['version'],
                        'facingAfter' => 90,
                    ],
                ],
            ],
        ]);
        self::assertTrue($turned['success'], json_encode($turned));
        self::assertSame('completed', $turned['data']['movement']['status']);
        self::assertSame(90, $turned['data']['movement']['piece']['facing']);
        self::assertSame(0, $turned['data']['movement']['currentSpeed']['stepsPerActionPoint']);
    }

    /**
     * Шаг по срезу маршрута: тело идёт по ломаной и доворачивает в конце.
     *
     * @return void
     */
    public function testAssistedMovementAcceptsPathSlice(): void
    {
        $setup = $this->movementSceneSetup();
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'movement-path-slice',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 132,
                            'y' => 132,
                            'surfaceLevel' => 0,
                        ],
                        'path' => [[
                            'x' => 100,
                            'y' => 132,
                            'surfaceLevel' => 0,
                            'facing' => 0,
                        ]],
                        'facingAfter' => 90,
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(132, $result['data']['movement']['piece']['x']);
        self::assertSame(132, $result['data']['movement']['piece']['y']);
        self::assertSame(90, $result['data']['movement']['piece']['facing']);
        self::assertSame(2, $result['data']['spent']);
    }

    /**
     * Поворот в движении больше половины freeTurn отклоняется.
     *
     * @return void
     */
    public function testAssistedMovementRejectsTooMuchPathTurn(): void
    {
        $setup = $this->movementSceneSetup();
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'movement-path-turn',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 132,
                            'y' => 132,
                            'surfaceLevel' => 0,
                        ],
                        'path' => [[
                            'x' => 100,
                            'y' => 132,
                            'surfaceLevel' => 0,
                            'facing' => 50,
                        ]],
                        'facingAfter' => 50,
                    ],
                ],
            ],
        ]);

        self::assertFalse($result['success'], json_encode($result));
        self::assertSame('GAME_INVALID', $result['error']['code']);
        self::assertSame('Game movement free turn is too large', $result['error']['message']);
    }

    /**
     * Подотрезок пути вне сектора карточки отклоняется.
     *
     * @return void
     */
    public function testAssistedMovementRejectsPathSegmentOutsideSector(): void
    {
        $setup = $this->movementSceneSetup();
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'movement-path-sector',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 140,
                            'y' => 140,
                            'surfaceLevel' => 0,
                        ],
                        'path' => [[
                            'x' => 140,
                            'y' => 100,
                            'surfaceLevel' => 0,
                            'facing' => 0,
                        ]],
                        'facingAfter' => 0,
                    ],
                ],
            ],
        ]);

        self::assertFalse($result['success'], json_encode($result));
        self::assertSame('GAME_INVALID', $result['error']['code']);
        self::assertSame('Game movement direction is not allowed', $result['error']['message']);
    }

    /**
     * Движение только вперёд не расширяет сектор доворотом тела на изломе.
     *
     * Оба подотрезка лежат в переднем секторе стартового взгляда, но их
     * суммарный изгиб 90° больше половины freeTurn: раньше такой шаг проходил
     * за счёт смены взгляда на вершине.
     *
     * @return void
     */
    public function testAssistedMovementRejectsForwardPathSharpBend(): void
    {
        $setup = $this->movementSceneSetup();
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'movement-forward-bend',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 193,
                            'y' => 116,
                            'surfaceLevel' => 0,
                        ],
                        'path' => [[
                            'x' => 135,
                            'y' => 135,
                            'surfaceLevel' => 0,
                            'facing' => 0,
                        ]],
                        'facingAfter' => 0,
                    ],
                ],
            ],
        ]);

        self::assertFalse($result['success'], json_encode($result));
        self::assertSame('GAME_INVALID', $result['error']['code']);
        self::assertSame('Game movement free turn is too large', $result['error']['message']);
    }

    /**
     * Плавный срез только вперёд в пределах половины freeTurn разрешён.
     *
     * @return void
     */
    public function testAssistedMovementAcceptsForwardPathGentleBend(): void
    {
        $setup = $this->movementSceneSetup();
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'movement-forward-gentle',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 170,
                            'y' => 134,
                            'surfaceLevel' => 0,
                        ],
                        'path' => [[
                            'x' => 135,
                            'y' => 112,
                            'surfaceLevel' => 0,
                            'facing' => 0,
                        ]],
                        'facingAfter' => 0,
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(170, $result['data']['movement']['piece']['x']);
        self::assertSame(134, $result['data']['movement']['piece']['y']);
    }

    /**
     * Мир с бойцом и соседом для шагов движения.
     *
     * @return array{gameId: int, sceneId: int, characterId: int, battleId: int, boardId: int, piece: GamePieceRecord}
     */
    private function movementSceneSetup(): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'movement-path-battle-' . $characterId,
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = (int) $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $pieceMap['character:' . $actorId]->getId(),
            $pieceMap['character:' . $actorId]->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $pieceMap['npc:' . $npcId]->getId(),
            $pieceMap['npc:' . $npcId]->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        return [
            'gameId' => $gameId,
            'sceneId' => $sceneId,
            'characterId' => $characterId,
            'battleId' => $battleId,
            'boardId' => $boardId,
            'piece' => $heroPiece,
        ];
    }

    /**
     * Шаг сквозь соседнюю фигуру отклоняется, даже если финиш свободен.
     *
     * Контактная зона ставит фигуры вплотную, и прямая к дальней точке может
     * задеть соседа. Проходить сквозь фигуру нельзя: клиент не должен строить
     * такой маршрут, а сервер обязан отказать, а не пропустить насквозь.
     *
     * @return void
     */
    public function testAssistedMovementRejectsStepThroughAdjacentPiece(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'contact-movement-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        // Герой стоит вплотную к НПС: центры в 64 единицах, радиусы по 32.
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            164,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            228,
            100,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        // Конец шага — контакт снизу от НПС; прямая задевает его круг.
        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'contact-movement-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 228,
                            'y' => 164,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($result['success'], json_encode($result));
        self::assertSame('GAME_INVALID', $result['error']['code']);
        self::assertSame('Game movement path is blocked', $result['error']['message']);
        $piece = $this->pieceMap($sceneId)['character:' . $actorId];
        self::assertSame(164, $piece->getX());
        self::assertSame(100, $piece->getY());
    }

    /**
     * Бой без привязки ходит по текущей сцене игры.
     *
     * @return void
     */
    public function testAssistedMovementUsesCurrentSceneWithoutBattleLink(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'loose-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        // Старый бой: сцена уже играется, а связь с ней не записана.
        (new GameSceneRepository($this->gateway()))->markCurrent($sceneId);
        $this->gateway()->open(GameBattleTable::class)->records()->update($battleId, ['scene_id' => null]);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'loose-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(164, $result['data']['movement']['piece']['x']);
    }

    /**
     * Повторяемый шаг процесса продолжается без закрытия процесса.
     *
     * @return void
     */
    public function testAssistedMovementRepeatsSelfEdgeStep(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'loop-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $first = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'loop-first',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run-loop',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run-loop',
                    'processStepCode' => 'run-loop',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($first['success'], json_encode($first));
        self::assertSame(164, $first['data']['movement']['piece']['x']);

        $second = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'loop-second',
            'expectedVersion' => $first['data']['version'],
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run-loop',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run-loop',
                    'processStepCode' => 'run-loop',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $first['data']['movement']['piece']['version'],
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 228,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($second['success'], json_encode($second));
        self::assertSame(228, $second['data']['movement']['piece']['x']);

        $aborted = $this->dispatch('game.abortProcess', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'loop-abort',
            'expectedBattleVersion' => $second['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
            'mode' => 'normal',
        ]);
        self::assertTrue($aborted['success'], json_encode($aborted));
    }

    /**
     * Препятствие останавливает фигуру в последней свободной точке.
     *
     * @return void
     */
    public function testAssistedMovementStopsBeforeObstacle(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'obstacle-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $npcPiece = $pieceMap['npc:' . $npcId];
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'obstacle',
            'shape' => ['type' => 'rect', 'x' => 190, 'y' => 70, 'w' => 20, 'h' => 60],
            'props' => ['height' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'obstacle-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 228,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('interrupted', $result['data']['movement']['status']);
        self::assertSame(164, $result['data']['movement']['piece']['x']);
        self::assertSame(1, $result['data']['spent']);
    }

    /**
     * Габарит движения уже базы: проход 40 единиц проходим, хотя база 64.
     *
     * @return void
     */
    public function testAssistedMovementFitsPassageNarrowerThanBase(): void
    {
        $setup = $this->movementSceneSetup();
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $setup['boardId'],
            'kind' => 'obstacle',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 60, 'w' => 24, 'h' => 20],
            'props' => ['kind' => 'table', 'height' => 32, 'blocksMovement' => true],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $setup['boardId'],
            'kind' => 'obstacle',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 120, 'w' => 24, 'h' => 20],
            'props' => ['kind' => 'table', 'height' => 32, 'blocksMovement' => true],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'narrow-passage-body',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(164, $result['data']['movement']['piece']['x']);
    }

    /**
     * Ещё более узкий проход открывает только сдвиг габарита операции.
     *
     * @return void
     */
    public function testAssistedMovementCautiousFitsNarrowerPassage(): void
    {
        $setup = $this->movementSceneSetup();
        foreach ([80, 110] as $y) {
            $this->gateway()->open(GameSceneElementTable::class)->records()->add([
                'board_id' => $setup['boardId'],
                'kind' => 'obstacle',
                'shape' => ['type' => 'rect', 'x' => 120, 'y' => $y, 'w' => 24, 'h' => 10],
                'props' => ['kind' => 'table', 'height' => 32, 'blocksMovement' => true],
                'sort_order' => 0,
                'target_board_id' => null,
            ]);
        }
        $rejected = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'cautious-passage-normal',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($rejected['success'], json_encode($rejected));
        self::assertSame('GAME_INVALID', $rejected['error']['code']);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $setup['gameId'],
            'battleId' => $setup['battleId'],
            'idempotencyKey' => 'cautious-passage-careful',
            'expectedVersion' => $this->battle($setup['battleId'])->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $setup['characterId']],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($setup['characterId'])->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $setup['piece']->getId(),
                        'expectedPieceVersion' => $setup['piece']->getVersion(),
                        'to' => [
                            'boardId' => $setup['boardId'],
                            'x' => 132,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(132, $result['data']['movement']['piece']['x']);
    }

    /**
     * Низкий настил — обычный шаг: уровень меняется, действие не рвётся.
     *
     * @return void
     */
    public function testAssistedMovementStepsOntoLowDeck(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'deck-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'support',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 80, 'w' => 120, 'h' => 40],
            'props' => ['kind' => 'bridge', 'elevation' => 16, 'height' => 16, 'speed' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'deck-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(1, $result['data']['movement']['piece']['surfaceLevel']);
        self::assertSame(1, $result['data']['spent']);
    }

    /**
     * Слишком высокий настил шагом не берётся: нужен подъём.
     *
     * @return void
     */
    public function testAssistedMovementRejectsHighDeck(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'high-deck-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'support',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 80, 'w' => 120, 'h' => 40],
            'props' => ['kind' => 'bridge', 'elevation' => 32, 'height' => 16, 'speed' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'high-deck-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertFalse($result['success']);
        self::assertSame('GAME_INVALID', $result['error']['code']);
    }

    /**
     * Высокий персонаж переступает настил, который не берёт средний.
     *
     * @return void
     */
    public function testAssistedMovementTallCharacterStepsOntoHigherDeck(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Tall', ['base' => 11, 'size' => -3]);
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'tall-deck-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        self::assertSame(88, $heroPiece->getHeight());
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'support',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 80, 'w' => 120, 'h' => 40],
            'props' => ['kind' => 'bridge', 'elevation' => 20, 'height' => 16, 'speed' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'tall-deck-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'run',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'processRuleCode' => 'run',
                    'processStepCode' => 'run-start',
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(1, $result['data']['movement']['piece']['surfaceLevel']);
    }

    /**
     * Полосу H/4…H/2 перешагивает только осторожное передвижение.
     *
     * @return void
     */
    public function testAssistedMovementCautiousStepsOntoMidDeck(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'mid-deck-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        self::assertSame(72, $heroPiece->getHeight());
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        // 30 единиц: больше H/4 (18), но не больше H/2 (36).
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'support',
            'shape' => ['type' => 'rect', 'x' => 120, 'y' => 80, 'w' => 120, 'h' => 40],
            'props' => ['kind' => 'bridge', 'elevation' => 30, 'height' => 16, 'speed' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $rejected = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'mid-deck-step',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($rejected['success'], json_encode($rejected));
        self::assertSame('GAME_INVALID', $rejected['error']['code']);

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'mid-deck-careful',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(1, $result['data']['movement']['piece']['surfaceLevel']);
        self::assertSame(2, $result['data']['spent']);
    }

    /**
     * На верх мебели фигура встаёт и спускается: цель проверяется по новому уровню.
     *
     * @return void
     */
    public function testAssistedMovementCautiousStepsOntoFurniture(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'furniture-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        // Стол 30: выше H/4 (18), но не выше H/2 (36).
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'obstacle',
            'shape' => ['type' => 'rect', 'x' => 140, 'y' => 80, 'w' => 120, 'h' => 40],
            'props' => ['kind' => 'table', 'height' => 30, 'blocksMovement' => true, 'blocksVision' => false],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        $rejected = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'furniture-step',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($rejected['success'], json_encode($rejected));
        self::assertSame('GAME_INVALID', $rejected['error']['code']);

        $climbed = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'furniture-careful',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 164,
                            'y' => 100,
                            'surfaceLevel' => 1,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($climbed['success'], json_encode($climbed));
        self::assertSame('completed', $climbed['data']['movement']['status']);
        self::assertSame(1, $climbed['data']['movement']['piece']['surfaceLevel']);
        self::assertSame(2, $climbed['data']['spent']);

        $descended = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'furniture-back',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'careful',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $climbed['data']['movement']['piece']['version'],
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 100,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($descended['success'], json_encode($descended));
        self::assertSame('completed', $descended['data']['movement']['status']);
        self::assertSame(0, $descended['data']['movement']['piece']['surfaceLevel']);
        self::assertSame(2, $descended['data']['spent']);
    }

    /**
     * Пачка шагов двигает фигуру одним действием и одним событием сцены.
     *
     * @return void
     */
    public function testAssistedMovementBatchAppliesWholeTurn(): void
    {
        $step = $this->runBatchStep();
        $result = $step['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movementBatch']['status']);
        self::assertSame(3, $result['data']['movementBatch']['applied']);
        self::assertSame(3, $result['data']['movementBatch']['total']);
        self::assertNull($result['data']['movementBatch']['error']);
        self::assertSame(292, $result['data']['movement']['piece']['x']);
        self::assertSame($step['piece']->getVersion() + 3, $result['data']['movement']['piece']['version']);
        self::assertSame($step['sheetBefore'] + 1, $result['data']['sheetVersion']);
        self::assertSame($step['chatBefore'] + 1, $this->chatMessageCount($step['gameId']));
        self::assertTrue($result['data']['movementBatch']['closed']);
        self::assertSame(0, $this->openProcessCount($step['battleId']));
        self::assertSame($step['sceneCommands'] + 1, $this->commandCount($step['gameId'], 'scene'));
        self::assertSame($step['actionCommands'] + 1, $this->commandCount($step['gameId'], 'action'));
    }

    /**
     * Пачка переключает процесс между бегом и ходьбой.
     *
     * @return void
     */
    public function testAssistedMovementBatchSwitchesProcess(): void
    {
        $step = $this->runBatchStep(false, true);
        $result = $step['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movementBatch']['status'], json_encode($result));
        self::assertSame(3, $result['data']['movementBatch']['applied'], json_encode($result));
        self::assertSame(292, $result['data']['movement']['piece']['x'], json_encode($result));
        self::assertSame($step['sheetBefore'] + 1, $result['data']['sheetVersion']);
        self::assertSame($step['chatBefore'] + 1, $this->chatMessageCount($step['gameId']));
        self::assertTrue($result['data']['movementBatch']['closed']);
        self::assertSame(0, $this->openProcessCount($step['battleId']));
        self::assertSame($step['sceneCommands'] + 1, $this->commandCount($step['gameId'], 'scene'));
        self::assertSame($step['actionCommands'] + 1, $this->commandCount($step['gameId'], 'action'));
    }

    /**
     * Пачка начинается с поворота и продолжает движение.
     *
     * @return void
     */
    public function testAssistedMovementBatchTurnsAndMoves(): void
    {
        $step = $this->runBatchStep(false, false, true);
        $result = $step['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movementBatch']['status']);
        self::assertSame(3, $result['data']['movementBatch']['applied']);
        self::assertSame($step['last']['x'], $result['data']['movement']['piece']['x']);
        self::assertSame($step['last']['y'], $result['data']['movement']['piece']['y']);
        self::assertSame(90, $result['data']['movement']['piece']['facing']);
        self::assertSame($step['sheetBefore'] + 1, $result['data']['sheetVersion']);
        self::assertSame($step['chatBefore'] + 1, $this->chatMessageCount($step['gameId']));
        self::assertTrue($result['data']['movementBatch']['closed']);
        self::assertSame(0, $this->openProcessCount($step['battleId']));
        self::assertSame($step['sceneCommands'] + 1, $this->commandCount($step['gameId'], 'scene'));
        self::assertSame($step['actionCommands'] + 1, $this->commandCount($step['gameId'], 'action'));
    }

    /**
     * Пачка останавливается на препятствии, сохраняя применённые шаги.
     *
     * @return void
     */
    public function testAssistedMovementBatchStopsAtObstacle(): void
    {
        $step = $this->runBatchStep(true);
        $result = $step['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('interrupted', $result['data']['movementBatch']['status']);
        self::assertSame(2, $result['data']['movementBatch']['applied']);
        self::assertSame(2, $result['data']['movementBatch']['total']);
        self::assertNull($result['data']['movementBatch']['error']);
        self::assertSame(196, $result['data']['movement']['piece']['x']);
        self::assertSame($step['sheetBefore'] + 1, $result['data']['sheetVersion']);
        self::assertSame($step['chatBefore'] + 1, $this->chatMessageCount($step['gameId']));
        self::assertTrue($result['data']['movementBatch']['closed']);
        self::assertSame(0, $this->openProcessCount($step['battleId']));
        self::assertSame($step['sceneCommands'] + 1, $this->commandCount($step['gameId'], 'scene'));
        self::assertSame($step['actionCommands'] + 1, $this->commandCount($step['gameId'], 'action'));
    }

    /**
     * Переход через парную площадку ведёт фигуру на другое поле.
     *
     * @return void
     */
    public function testAssistedMovementCrossesPairedLanding(): void
    {
        $step = $this->runPortalStep(true);
        $result = $step['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame($step['upperBoardId'], $result['data']['movement']['piece']['boardId']);
        self::assertSame(330, $result['data']['movement']['piece']['x']);
        self::assertSame(100, $result['data']['movement']['piece']['y']);
        self::assertSame(0, $result['data']['movement']['piece']['surfaceLevel']);
    }

    /**
     * Без парной площадки смена поля отклоняется.
     *
     * @return void
     */
    public function testAssistedMovementRejectsUnpairedLanding(): void
    {
        $result = $this->runPortalStep(false)['result'];

        self::assertFalse($result['success']);
        self::assertSame('GAME_INVALID', $result['error']['code']);
    }

    /**
     * Открытая дверь в стене проходима: сервер вырезает проём, как навмеш.
     *
     * @return void
     */
    public function testAssistedMovementPassesOpenDoor(): void
    {
        $result = $this->runDoorStep('open')['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('completed', $result['data']['movement']['status']);
        self::assertSame(164, $result['data']['movement']['piece']['x']);
    }

    /**
     * Закрытая дверь стену не прорезает.
     *
     * @return void
     */
    public function testAssistedMovementStopsAtClosedDoor(): void
    {
        $result = $this->runDoorStep('closed')['result'];

        self::assertTrue($result['success'], json_encode($result));
        self::assertSame('interrupted', $result['data']['movement']['status']);
        self::assertLessThan(164, $result['data']['movement']['piece']['x']);
    }

    /**
     * Круг у косяка открытой двери не проходит сквозь стену.
     *
     * @return void
     */
    public function testAssistedMovementStopsAtOpenDoorJamb(): void
    {
        $result = $this->runDoorStep('open', 84)['result'];

        if ($result['success']) {
            self::assertNotSame('completed', $result['data']['movement']['status']);
            self::assertLessThan(164, $result['data']['movement']['piece']['x']);
        }
    }

    /**
     * Готовит бой и отправляет три шага одного процесса одной пачкой.
     *
     * @param bool $withWall Перекрыть путь после первого шага.
     * @param bool $mixed Чередовать бег и ходьбу.
     * @param bool $withTurn Начать с поворота.
     *
     * @return array{
     *     result: array<string, mixed>,
     *     gameId: int,
     *     battleId: int,
     *     piece: GamePieceRecord,
     *     last: array{x: int, y: int},
     *     sheetBefore: int,
     *     chatBefore: int,
     *     sceneCommands: int,
     *     actionCommands: int
     * }
     */
    private function runBatchStep(bool $withWall = false, bool $mixed = false, bool $withTurn = false): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Runner');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'batch-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);
        if ($withWall) {
            $this->gateway()->open(GameSceneElementTable::class)->records()->add([
                'board_id' => $boardId,
                'kind' => 'obstacle',
                'shape' => ['type' => 'wall', 'width' => 16, 'points' => [[220, 0], [220, 400]]],
                'props' => ['height' => 128, 'material' => 'plaster', 'blocksVision' => true, 'blocksMovement' => true],
                'sort_order' => 0,
                'target_board_id' => null,
            ]);
        }
        $batch = [];
        if ($withTurn) {
            $batch[] = [
                'code' => 'turn',
                'processRuleCode' => null,
                'processStepCode' => null,
                'processRepeatable' => false,
                'turn' => [
                    'pieceId' => $heroPiece->getId(),
                    'expectedPieceVersion' => $heroPiece->getVersion(),
                    'facingAfter' => 90,
                ],
            ];
            foreach ([[100, 164], [100, 228]] as $index => [$x, $y]) {
                $code = $index === 0 ? 'run-loop' : 'step';
                $process = $code === 'step' ? null : $code;
                $batch[] = [
                    'code' => $code,
                    'processRuleCode' => $process,
                    'processStepCode' => $process,
                    'processRepeatable' => $process !== null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => $x,
                            'y' => $y,
                            'surfaceLevel' => 0,
                        ],
                        'facingAfter' => 90,
                    ],
                ];
            }
            $last = ['x' => 100, 'y' => 228];
        } else {
            $points = $withWall ? [164, 228] : [164, 228, 292];
            $codes = $mixed ? ['run-loop', 'step', 'run-loop'] : array_fill(0, count($points), 'run-loop');
            foreach ($points as $index => $x) {
                $code = $codes[$index];
                $process = $code === 'step' ? null : $code;
                $batch[] = [
                    'code' => $code,
                    'processRuleCode' => $process,
                    'processStepCode' => $process,
                    'processRepeatable' => $process !== null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        ...($index === 0 ? ['expectedPieceVersion' => $heroPiece->getVersion()] : []),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => $x,
                            'y' => 100,
                            'surfaceLevel' => 0,
                        ],
                        'facingAfter' => 0,
                    ],
                ];
            }
            $last = ['x' => (int) end($points), 'y' => 100];
        }
        $sceneCommands = $this->commandCount($gameId, 'scene');
        $actionCommands = $this->commandCount($gameId, 'action');
        $sheetBefore = $this->characterFacade()->get($characterId)->getActualVersion();
        $chatBefore = $this->chatMessageCount($gameId);

        return [
            'result' => $this->dispatch('game.runAction', [
                'gameId' => $gameId,
                'battleId' => $battleId,
                'idempotencyKey' => 'movement-batch',
                'expectedVersion' => $this->battle($battleId)->getStateVersion(),
                'action' => [
                    'phase' => 'declare',
                    'kind' => 'action',
                    'code' => 'run-loop',
                    'actor' => ['type' => 'character', 'id' => $characterId],
                    'context' => [
                        'expectedSheetVersion' => $sheetBefore,
                        'followUpTargetKey' => null,
                        'closeProcess' => true,
                        'movementBatch' => $batch,
                    ],
                ],
            ]),
            'gameId' => $gameId,
            'battleId' => $battleId,
            'piece' => $heroPiece,
            'last' => $last,
            'sheetBefore' => $sheetBefore,
            'chatBefore' => $chatBefore,
            'sceneCommands' => $sceneCommands,
            'actionCommands' => $actionCommands,
        ];
    }

    /**
     * Число открытых процессов боя.
     *
     * @param int $battleId Бой.
     *
     * @return int Число.
     */
    private function openProcessCount(int $battleId): int
    {
        return count((new GameProcessRepository($this->gateway()))->findOpenForBattle($battleId));
    }

    /**
     * Число команд игры указанного источника.
     *
     * @param int $gameId Игра.
     * @param string $source Источник.
     *
     * @return int Число.
     */
    private function commandCount(int $gameId, string $source): int
    {
        $count = 0;
        foreach ((new GameCommandRepository($this->gateway()))->getListByGame($gameId) as $row) {
            if ($row['source'] === $source) {
                $count += 1;
            }
        }

        return $count;
    }

    /**
     * Число сообщений игрового чата.
     *
     * @param int $gameId Игра.
     *
     * @return int Число.
     */
    private function chatMessageCount(int $gameId): int
    {
        $chatId = $this->gameFacade()->get($gameId)->getGameChatId();
        self::assertNotNull($chatId);

        return count($this->gateway()->open(ChatMessageTable::class)->records()->getList(new ListQuery(
            new FilterGroup('AND', [new FilterCondition('chat_id', '=', $chatId)]),
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows());
    }

    /**
     * Готовит бой со стеной и дверью, затем ведёт героя сквозь дверь.
     *
     * @param string $state Состояние двери: open или closed.
     *
     * @return array{result: array<string, mixed>} Ответ сервера.
     */
    private function runDoorStep(string $state, int $y = 100): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'door-battle-' . $state,
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            $y,
            0,
            0,
        );
        // Узкая фигура проходит в дверной проём: запас проёма — радиус тела.
        $this->gateway()->open(GamePieceTable::class)->records()->update(
            $heroPiece->getId(),
            ['radius' => 16],
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            500,
            400,
            0,
            0,
        );
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'obstacle',
            'shape' => ['type' => 'wall', 'width' => 16, 'points' => [[140, 0], [140, 400]]],
            'props' => ['height' => 128, 'material' => 'plaster', 'blocksVision' => true, 'blocksMovement' => true],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'opening',
            'shape' => ['type' => 'wall', 'width' => 16, 'points' => [[140, 80], [140, 120]]],
            'props' => ['kind' => 'door', 'sill' => 0, 'state' => $state, 'lintel' => 0, 'blocksVision' => true],
            'sort_order' => 1,
            'target_board_id' => null,
        ]);
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        return [
            'result' => $this->dispatch('game.runAction', [
                'gameId' => $gameId,
                'battleId' => $battleId,
                'idempotencyKey' => 'door-run-' . $state . '-' . $y,
                'expectedVersion' => $this->battle($battleId)->getStateVersion(),
                'action' => [
                    'phase' => 'declare',
                    'kind' => 'action',
                    'code' => 'run',
                    'actor' => ['type' => 'character', 'id' => $characterId],
                    'context' => [
                        'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                        'followUpTargetKey' => null,
                        'processRuleCode' => 'run',
                        'processStepCode' => 'run-start',
                        'movement' => [
                            'pieceId' => $heroPiece->getId(),
                            'expectedPieceVersion' => $heroPiece->getVersion(),
                            'to' => [
                                'boardId' => $boardId,
                                'x' => 164,
                                'y' => $y,
                                'surfaceLevel' => 0,
                            ],
                        ],
                    ],
                ],
            ]),
        ];
    }

    /**
     * Готовит бой с площадкой перехода и делает шаг на неё.
     *
     * @param bool $paired Есть ли обратная площадка на верхнем поле.
     *
     * @return array{result: array<string, mixed>, upperBoardId: int} Ответ и поле.
     */
    private function runPortalStep(bool $paired): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'portal-battle-' . ($paired ? 'paired' : 'unpaired'),
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $upperBoardId = $this->gateway()->open(GameSceneBoardTable::class)->records()->add([
            'scene_id' => $sceneId,
            'name' => 'Upper',
            'sort_order' => 1,
            'base_file_id' => null,
            'base_file_width' => null,
            'base_file_height' => null,
            'bound_width' => 640,
            'bound_height' => 480,
            'occupancy_cell' => 16,
            'z_quantum' => 16,
            'grid_step' => 32,
        ]);
        $this->gateway()->open(GameSceneEnclosureTable::class)->records()->add([
            'scene_id' => $sceneId,
            'parent_board_id' => $boardId,
            'child_board_id' => $upperBoardId,
            'footprint' => ['type' => 'rect', 'x' => 40, 'y' => 20, 'w' => 640, 'h' => 480],
            'elevation' => 0,
            'label' => null,
            'sort_order' => 0,
        ]);
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'opening',
            'shape' => ['type' => 'rect', 'x' => 340, 'y' => 80, 'w' => 60, 'h' => 40],
            'props' => ['kind' => 'stairs', 'state' => 'open', 'sill' => 0, 'lintel' => 0, 'blocksVision' => false],
            'sort_order' => 0,
            'target_board_id' => $upperBoardId,
        ]);
        if ($paired) {
            $this->gateway()->open(GameSceneElementTable::class)->records()->add([
                'board_id' => $upperBoardId,
                'kind' => 'opening',
                'shape' => ['type' => 'rect', 'x' => 300, 'y' => 100, 'w' => 60, 'h' => 40],
                'props' => ['kind' => 'stairs', 'state' => 'open', 'sill' => 0, 'lintel' => 0, 'blocksVision' => false],
                'sort_order' => 0,
                'target_board_id' => $boardId,
            ]);
        }

        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            250,
            90,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            500,
            400,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);

        return [
            'result' => $this->dispatch('game.runAction', [
                'gameId' => $gameId,
                'battleId' => $battleId,
                'idempotencyKey' => 'portal-run-' . ($paired ? 'paired' : 'unpaired'),
                'expectedVersion' => $this->battle($battleId)->getStateVersion(),
                'action' => [
                    'phase' => 'declare',
                    'kind' => 'action',
                    'code' => 'run',
                    'actor' => ['type' => 'character', 'id' => $characterId],
                    'context' => [
                        'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                        'followUpTargetKey' => null,
                        'processRuleCode' => 'run',
                        'processStepCode' => 'run-start',
                        'movement' => [
                            'pieceId' => $heroPiece->getId(),
                            'expectedPieceVersion' => $heroPiece->getVersion(),
                            'to' => [
                                'boardId' => $upperBoardId,
                                'x' => 330,
                                'y' => 100,
                                'surfaceLevel' => 0,
                            ],
                        ],
                    ],
                ],
            ]),
            'upperBoardId' => $upperBoardId,
        ];
    }

    /**
     * Старт в препятствии не даёт начать движение.
     *
     * @return void
     */
    public function testAssistedMovementRejectsBlockedStart(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'blocked-battle',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $battleId = $started['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieceMap = $this->pieceMap($sceneId);
        $actorId = $this->characterRepository()->getByPair($gameId, $characterId)->getId();
        $heroPiece = $pieceMap['character:' . $actorId];
        $npcPiece = $pieceMap['npc:' . $npcId];
        $heroPiece = $this->scenePieces()->movePiece(
            $this->actor(),
            $heroPiece->getId(),
            $heroPiece->getVersion(),
            $boardId,
            100,
            100,
            0,
            0,
        );
        $this->scenePieces()->movePiece(
            $this->actor(),
            $npcPiece->getId(),
            $npcPiece->getVersion(),
            $boardId,
            300,
            300,
            0,
            0,
        );
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'assisted',
        );
        $this->battleRepository()->replaceTurnOrder($battleId, [
            ['type' => 'character', 'id' => $characterId, 'initiative' => 10],
            ['type' => 'npc', 'id' => $npcId, 'initiative' => 5],
        ], 0, 1);
        $this->gateway()->open(GamePieceTable::class)->records()->update(
            $heroPiece->getId(),
            ['x' => 0, 'y' => 0],
        );

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'blocked-run',
            'expectedVersion' => $this->battle($battleId)->getStateVersion(),
            'action' => [
                'phase' => 'declare',
                'kind' => 'action',
                'code' => 'step',
                'actor' => ['type' => 'character', 'id' => $characterId],
                'context' => [
                    'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                    'followUpTargetKey' => null,
                    'movement' => [
                        'pieceId' => $heroPiece->getId(),
                        'expectedPieceVersion' => $heroPiece->getVersion(),
                        'to' => [
                            'boardId' => $boardId,
                            'x' => 64,
                            'y' => 0,
                            'surfaceLevel' => 0,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($result['success']);
        self::assertSame('GAME_INVALID', $result['error']['code']);
    }

    /**
     * `draft`-сцена не привязывается и не оставляет бой после отказа.
     *
     * @return void
     */
    public function testDraftSceneIsNotLinkable(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->startSession($gameId);

        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'draft-battle',
            'participants' => [['type' => 'character', 'id' => $characterId]],
            'sceneId' => $sceneId,
        ]);

        self::assertFalse($battle['success']);
        self::assertSame('GAME_INVALID', $battle['error']['code']);
        self::assertSame('draft', $this->sceneStatus($sceneId));
        self::assertSame([], $this->pieceMap($sceneId));
        self::assertSame([], $this->battleRepository()->findIdsBySession($this->sessionId($gameId)));
    }

    /**
     * Смена состава боя добавляет и снимает фигуры, не трогая позиции и объекты.
     *
     * @return void
     */
    public function testRosterSyncAddsRemovesAndKeepsPlacement(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $firstId = $this->admit($world->getId(), $gameId, 'First');
        $secondId = $this->admit($world->getId(), $gameId, 'Second');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'roster-battle',
            'participants' => [
                ['type' => 'character', 'id' => $firstId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($battle['success']);
        $battleId = $battle['data']['battleId'];
        $boardId = $this->sceneBoard($sceneId);
        $pieces = $this->pieceMap($sceneId);
        $firstKey = 'character:' . $this->characterRepository()->getByPair($gameId, $firstId)->getId();
        $firstPiece = $pieces[$firstKey];
        $this->scenePieces()->movePiece($this->actor(), $firstPiece->getId(), 1, $boardId, 100, 100);
        $cart = $this->scenePieces()->addPiece(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            'object',
            null,
            'Cart',
        );
        $npcPiece = $pieces['npc:' . $npcId];
        $this->scenePieces()->movePiece($this->actor(), $npcPiece->getId(), 1, $boardId, 200, 150);
        $beforeVersion = $this->stateVersion($sceneId);

        $changed = $this->dispatch('game.setBattleRoster', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'roster-1',
            'participants' => [
                ['type' => 'character', 'id' => $secondId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'expectedVersion' => $battle['data']['version'],
        ]);

        self::assertTrue($changed['success']);
        self::assertSame(2, $changed['data']['version']);
        self::assertGreaterThan($beforeVersion, $this->stateVersion($sceneId));
        $after = $this->pieceMap($sceneId);
        $secondKey = 'character:' . $this->characterRepository()->getByPair($gameId, $secondId)->getId();
        self::assertArrayNotHasKey($firstKey, $after);
        self::assertArrayHasKey($secondKey, $after);
        self::assertSame($npcPiece->getId(), $after['npc:' . $npcId]->getId());
        $byId = $this->piecesById($sceneId);
        self::assertArrayHasKey($npcPiece->getId(), $byId);
        self::assertSame([200, 150], [$byId[$npcPiece->getId()]->getX(), $byId[$npcPiece->getId()]->getY()]);
        self::assertArrayHasKey($cart->getId(), $byId);
        self::assertSame('Cart', $byId[$cart->getId()]->getLabel());

        $stableVersion = $this->stateVersion($sceneId);
        $same = $this->dispatch('game.setBattleRoster', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'roster-2',
            'participants' => [
                ['type' => 'character', 'id' => $secondId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'expectedVersion' => 2,
        ]);
        self::assertTrue($same['success']);
        self::assertSame($stableVersion, $this->stateVersion($sceneId));
        self::assertSame($npcPiece->getId(), $this->pieceMap($sceneId)['npc:' . $npcId]->getId());

        $removed = $this->dispatch('game.setBattleRoster', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'roster-3',
            'participants' => [['type' => 'character', 'id' => $secondId]],
            'expectedVersion' => 3,
        ]);
        self::assertTrue($removed['success']);
        self::assertArrayNotHasKey('npc:' . $npcId, $this->pieceMap($sceneId));
        self::assertArrayHasKey($secondKey, $this->pieceMap($sceneId));
    }

    /**
     * Повтор старта с тем же ключом не создаёт вторые фигуры.
     *
     * @return void
     */
    public function testStartReplayDoesNotDuplicatePieces(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $body = [
            'gameId' => $gameId,
            'idempotencyKey' => 'replay-battle',
            'participants' => [['type' => 'character', 'id' => $characterId]],
            'sceneId' => $sceneId,
        ];

        $first = $this->dispatch('game.startBattle', $body);
        $second = $this->dispatch('game.startBattle', $body);

        self::assertTrue($first['success']);
        self::assertTrue($second['success']);
        self::assertSame($first['data']['battleId'], $second['data']['battleId']);
        self::assertCount(1, $this->pieceMap($sceneId));
    }

    /**
     * Мир с расой на второй ревизии.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithRace(): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('razrabotka');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'height' => [
                    'min' => ['base' => 7, 'size' => -3],
                    'avg' => ['base' => 9, 'size' => -3],
                    'max' => ['base' => 11, 'size' => -3],
                ],
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('action-points', new RuleVersionBody('resource', 'Action points', '', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 4, 'adjustments' => []],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('step', new RuleVersionBody('ability', 'Step', '', [
                'type' => 'action',
                'zones' => ['or' => ['kind' => 'automatic']],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => 1,
                ]],
                'operations' => [[
                    'type' => 'movement',
                    'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                    'freeTurn' => ['free' => true, 'maxDegrees' => 90],
                    'distance' => ['horizontal' => [
                        'min' => ['type' => 'current_movement_step', 'multiplier' => 1],
                        'max' => [
                            'type' => 'size_gap_times_step',
                            'characteristic_code_from' => 'strength',
                            'characteristic_code_to' => 'weight',
                            'base_steps' => 2,
                            'gap_multiplier' => 1,
                        ],
                        'minInclusive' => true,
                        'maxInclusive' => true,
                    ]],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('turn', new RuleVersionBody('ability', 'Turn', '', [
                'type' => 'action',
                'combat_action' => 'turn',
                'zones' => ['or' => ['kind' => 'automatic']],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => 1,
                ]],
                'operations' => [[
                    'type' => 'turn',
                    'maxDegrees' => 180,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('careful', new RuleVersionBody('ability', 'Careful', '', [
                'type' => 'action',
                'zones' => ['or' => ['kind' => 'automatic']],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => 2,
                ]],
                'operations' => [[
                    'type' => 'movement',
                    'allowedDirections' => ['horizontal' => ['front', 'flank', 'rear'], 'vertical' => []],
                    'freeTurn' => ['free' => true, 'maxDegrees' => 90],
                    'distance' => ['horizontal' => [
                        'min' => ['type' => 'steps', 'count' => 0],
                        'max' => ['type' => 'current_movement_step', 'multiplier' => 1],
                        'minInclusive' => false,
                        'maxInclusive' => true,
                    ]],
                    'stepHeight' => [
                        'type' => 'change_size',
                        'expression' => ['type' => 'height'],
                        'size_delta' => -1,
                    ],
                    'clearanceShift' => -1,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('run', new RuleVersionBody('ability', 'Run', '', [
                'type' => 'process',
                'zones' => ['or' => ['kind' => 'automatic']],
                'process' => [
                    'steps' => [[
                        'code' => 'run-start',
                        'name' => 'Бег',
                        'costs' => [['amount' => 1, 'resource_code' => 'action-points']],
                        'operations' => [[
                            'type' => 'movement',
                            'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                            'distance' => ['horizontal' => [
                                'min' => ['type' => 'current_movement_step', 'multiplier' => 1],
                                'max' => [
                                    'type' => 'size_gap_times_step',
                                    'characteristic_code_from' => 'strength',
                                    'characteristic_code_to' => 'weight',
                                    'base_steps' => 2,
                                    'gap_multiplier' => 1,
                                ],
                                'minInclusive' => true,
                                'maxInclusive' => true,
                            ]],
                        ]],
                        'description' => 'Часть бега.',
                    ], [
                        'code' => 'run-continue',
                        'name' => 'Продолжение бега',
                        'costs' => [['amount' => 1, 'resource_code' => 'action-points']],
                        'operations' => [[
                            'type' => 'movement',
                            'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                            'distance' => ['horizontal' => [
                                'min' => ['type' => 'current_movement_step', 'multiplier' => 1],
                                'max' => [
                                    'type' => 'size_gap_times_step',
                                    'characteristic_code_from' => 'strength',
                                    'characteristic_code_to' => 'weight',
                                    'base_steps' => 2,
                                    'gap_multiplier' => 1,
                                ],
                                'minInclusive' => true,
                                'maxInclusive' => true,
                            ]],
                        ]],
                        'description' => 'Следующая часть бега.',
                    ]],
                    'start_step_code' => 'run-start',
                    'exit_step_codes' => ['run-continue'],
                    'transition' => ['mode' => 'chain', 'direction' => 'forward', 'max_shift' => 1],
                    'failure' => 'end_action',
                ],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('run-loop', new RuleVersionBody('ability', 'Run loop', '', [
                'type' => 'process',
                'zones' => ['or' => ['kind' => 'automatic']],
                'process' => [
                    'steps' => [[
                        'code' => 'run-loop',
                        'name' => 'Бег',
                        'costs' => [['amount' => 1, 'resource_code' => 'action-points']],
                        'operations' => [[
                            'type' => 'movement',
                            'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                            'distance' => ['horizontal' => [
                                'min' => ['type' => 'current_movement_step', 'multiplier' => 1],
                                'max' => [
                                    'type' => 'size_gap_times_step',
                                    'characteristic_code_from' => 'strength',
                                    'characteristic_code_to' => 'weight',
                                    'base_steps' => 2,
                                    'gap_multiplier' => 1,
                                ],
                                'minInclusive' => true,
                                'maxInclusive' => true,
                            ]],
                        ]],
                        'description' => 'Повторяемая часть бега.',
                    ]],
                    'start_step_code' => 'run-loop',
                    'transition' => [
                        'mode' => 'custom',
                        'edges' => [['from' => 'run-loop', 'to' => 'run-loop']],
                    ],
                ],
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
     * Второе поле сцены.
     *
     * @param int $sceneId Сцена.
     * @param string $name Имя поля.
     * @param int $sortOrder Порядок.
     *
     * @return int Id поля.
     */
    private function addSceneBoard(int $sceneId, string $name, int $sortOrder): int
    {
        return $this->gateway()->open(GameSceneBoardTable::class)->records()->add([
            'scene_id' => $sceneId,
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
     * Вложение дочернего поля в родительское.
     *
     * @param int $sceneId Сцена.
     * @param int $parentBoardId Родитель.
     * @param int $childBoardId Ребёнок.
     *
     * @return void
     */
    private function addSceneEnclosure(int $sceneId, int $parentBoardId, int $childBoardId): void
    {
        $this->gateway()->open(GameSceneEnclosureTable::class)->records()->add([
            'scene_id' => $sceneId,
            'parent_board_id' => $parentBoardId,
            'child_board_id' => $childBoardId,
            'footprint' => ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 320, 'h' => 240],
            'elevation' => 0,
            'label' => null,
            'sort_order' => 0,
        ]);
    }

    /**
     * Проём, ведущий на другое поле.
     *
     * @param int $boardId Поле.
     * @param array<string, mixed> $shape Геометрия.
     * @param int $targetBoardId Куда ведёт.
     *
     * @return int Id проёма.
     */
    private function addOpening(int $boardId, array $shape, int $targetBoardId): int
    {
        return $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'opening',
            'shape' => $shape,
            'props' => ['kind' => 'teleport', 'state' => 'open'],
            'sort_order' => 0,
            'target_board_id' => $targetBoardId,
        ]);
    }

    /**
     * Сцена с общей стены поперёк линии удара.
     *
     * @param int $boardId Поле.
     *
     * @return void
     */
    private function addWall(int $boardId): void
    {
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'obstacle',
            'shape' => ['type' => 'wall', 'width' => 16, 'points' => [[200, 0], [200, 400]]],
            'props' => ['height' => 128, 'blocksVision' => true, 'blocksMovement' => true],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
    }

    /**
     * Дверь в стене поперёк линии удара.
     *
     * @param int $boardId Поле.
     * @param string $state open или closed.
     * @param bool $blocksVision Перекрывает ли створка обзор.
     *
     * @return int Id проёма.
     */
    private function addDoor(int $boardId, string $state, bool $blocksVision = true): int
    {
        return $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'opening',
            'shape' => ['type' => 'wall', 'width' => 16, 'points' => [[200, 80], [200, 120]]],
            'props' => [
                'kind' => 'door',
                'state' => $state,
                'sill' => 0,
                'lintel' => 0,
                'blocksVision' => $blocksVision,
                'blocksMovement' => true,
            ],
            'sort_order' => 1,
            'target_board_id' => null,
        ]);
    }

    /**
     * Плита этажа: террейн на всё поле.
     *
     * @param int $boardId Поле.
     *
     * @return void
     */
    private function addTerrain(int $boardId): void
    {
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'terrain',
            'shape' => ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480],
            'props' => ['kind' => 'grass', 'speed' => 100],
            'sort_order' => 0,
            'target_board_id' => null,
        ]);
    }

    /**
     * Колодец лестницы в плите этажа.
     *
     * @param int $boardId Поле.
     *
     * @return void
     */
    private function addStairsHole(int $boardId): void
    {
        $this->gateway()->open(GameSceneElementTable::class)->records()->add([
            'board_id' => $boardId,
            'kind' => 'opening',
            'shape' => ['type' => 'rect', 'x' => 80, 'y' => 80, 'w' => 40, 'h' => 40],
            'props' => ['kind' => 'stairs', 'state' => 'open', 'blocksVision' => false],
            'sort_order' => 1,
            'target_board_id' => null,
        ]);
    }

    /**
     * Вложение на всё поле с заданной отметкой.
     *
     * @param int $sceneId Сцена.
     * @param int $parentBoardId Родитель.
     * @param int $childBoardId Ребёнок.
     * @param int $elevation Отметка.
     *
     * @return void
     */
    private function addSceneEnclosureFull(int $sceneId, int $parentBoardId, int $childBoardId, int $elevation): void
    {
        $this->gateway()->open(GameSceneEnclosureTable::class)->records()->add([
            'scene_id' => $sceneId,
            'parent_board_id' => $parentBoardId,
            'child_board_id' => $childBoardId,
            'footprint' => ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 640, 'h' => 480],
            'elevation' => $elevation,
            'label' => null,
            'sort_order' => 0,
        ]);
    }

    /**
     * Персонаж, допущенный в игру.
     *
     * @param int $spaceId Мир.
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int Id персонажа Character.
     */
    private function admit(int $spaceId, int $gameId, string $name, ?array $height = null, int $actionPoints = 4): int
    {
        $characterId = $this->addCharacter($spaceId, $name);
        $this->characterFacade()->replaceMigrated($characterId, $name, true, $this->storedChoices($name, $height), [
            'abilityLevels' => [],
            'resources' => [['ruleCode' => 'action-points', 'current' => $actionPoints]],
            'characteristicPurchases' => [
                ['characteristicCode' => 'strength', 'value' => ['base' => 3, 'size' => 0]],
            ],
        ], 2, 1);
        $this->membershipFacade()->submit($gameId, $characterId, $this->ownerUserId);
        $this->membershipFacade()->approve($gameId, $characterId, 2, 1);

        return $characterId;
    }

    /**
     * Персонаж мира.
     *
     * @param int $spaceId Мир.
     * @param string $name Имя.
     *
     * @return int Id.
     */
    private function addCharacter(int $spaceId, string $name): int
    {
        return $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'spaceId' => $spaceId,
            'rulesRevision' => 1,
            'name' => $name,
            'choices' => ['race' => 'human'],
            'sheet' => ['hp' => 1],
            'visibilityFields' => [],
            'active' => true,
        ]));
    }

    /**
     * Выборы листа.
     *
     * @param string $name Имя.
     * @param array{base: int, size: int}|null $height Рост.
     *
     * @return array<string, mixed> Выборы.
     */
    private function storedChoices(string $name, ?array $height = null): array
    {
        return [
            'name' => $name,
            'raceCode' => 'human',
            'height' => $height,
            'abilities' => [],
            'inventory' => [],
            'characteristicPurchases' => [['characteristicCode' => 'strength', 'cost' => 2]],
            'customRules' => [],
            'active' => true,
        ];
    }

    /**
     * Текущий пул хода персонажа.
     *
     * @param int $characterId Персонаж.
     *
     * @return int Значение.
     */
    private function actionPointsOf(int $characterId): int
    {
        $resources = $this->characterFacade()->get($characterId)->getSheet()['resources'] ?? [];
        self::assertIsArray($resources);
        foreach ($resources as $row) {
            if (is_array($row) && ($row['ruleCode'] ?? null) === 'action-points') {
                self::assertIsInt($row['current'] ?? null);

                return $row['current'];
            }
        }

        self::fail('Action points are missing');
    }

    /**
     * NPC игры.
     *
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int Id NPC.
     */
    private function addNpc(int $gameId, string $name): int
    {
        return (new GameNpcRepository($this->gateway()))->add(
            $gameId,
            $name,
            ['name' => $name],
            ['scope' => 'all', 'userIds' => [], 'sections' => []],
        )->getId();
    }

    /**
     * Открывает сессию.
     *
     * @param int $gameId Игра.
     *
     * @return void
     */
    private function startSession(int $gameId): void
    {
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
    }

    /**
     * Переводит сцену в фазу.
     *
     * @param int $sceneId Сцена.
     * @param string $phase Фаза.
     *
     * @return void
     */
    private function setPhase(int $sceneId, string $phase): void
    {
        $this->factory()->createState($this->gameApplication()->getLocator())->setPhase(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            $phase,
        );
    }

    /**
     * Id сессии игры.
     *
     * @param int $gameId Игра.
     *
     * @return int Сессия.
     */
    private function sessionId(int $gameId): int
    {
        $sessionId = (new GameSessionRepository($this->gateway()))->findSessionId($gameId);
        self::assertIsInt($sessionId);

        return $sessionId;
    }

    /**
     * Бой на сцене с персонажем и НПС.
     *
     * @param string $key Ключ идемпотентности.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int} Игра, бой, сцена, персонаж, НПС.
     */
    private function sceneBattle(string $key): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $npcId = $this->addNpc($gameId, 'Guard');
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'strike-scene-' . $key,
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'npc', 'id' => $npcId],
            ],
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));

        return [$gameId, $started['data']['battleId'], $sceneId, $characterId, $npcId];
    }

    /**
     * Бой на сцене с несколькими НПС и политикой.
     *
     * @param list<string> $names Имена НПС.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: list<int>} Игра, бой, сцена, персонаж, НПС.
     */
    private function sceneBattleWithNpcs(array $names): array
    {
        $world = $this->worldWithRace();
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $participants = [['type' => 'character', 'id' => $characterId]];
        $npcIds = [];
        foreach ($names as $name) {
            $npcId = $this->addNpc($gameId, $name);
            $npcIds[] = $npcId;
            $participants[] = ['type' => 'npc', 'id' => $npcId];
        }
        $this->startSession($gameId);
        $this->setPhase($sceneId, 'preparing');
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'spell-scene-' . implode('-', $names),
            'participants' => $participants,
            'sceneId' => $sceneId,
        ]);
        self::assertTrue($started['success'], json_encode($started));
        $order = [['type' => 'character', 'id' => $characterId, 'initiative' => 10]];
        foreach ($npcIds as $index => $npcId) {
            $order[] = ['type' => 'npc', 'id' => $npcId, 'initiative' => 9 - $index];
        }
        $this->battleRepository()->replaceTurnOrder($started['data']['battleId'], $order, 0, 1);

        return [$gameId, $started['data']['battleId'], $sceneId, $characterId, $npcIds];
    }

    /**
     * Меняет политику сцены.
     *
     * @param int $sceneId Сцена.
     * @param string $policy Политика.
     *
     * @return void
     */
    private function setScenePolicy(int $sceneId, string $policy): void
    {
        $this->factory()->createPolicy($this->gameApplication()->getLocator())->set(
            $this->actor(),
            $sceneId,
            $this->stateVersion($sceneId),
            $policy,
        );
    }

    /**
     * Ставит фигуру сцены в точку поля.
     *
     * @param int $sceneId Сцена.
     * @param string $pieceKey Ключ фигуры `kind:id`.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     *
     * @return void
     */
    private function moveScenePiece(int $sceneId, string $pieceKey, int $boardId, int $x, int $y): void
    {
        $piece = $this->pieceMap($sceneId)[$pieceKey];
        $this->scenePieces()->movePiece(
            $this->actor(),
            $piece->getId(),
            $piece->getVersion(),
            $boardId,
            $x,
            $y,
            0,
            0,
        );
    }

    /**
     * Ключ фигуры персонажа: фигура хранит `game_character.id`.
     *
     * @param int $gameId Игра.
     * @param int $characterId Character id.
     *
     * @return string Ключ фигуры.
     */
    private function characterKey(int $gameId, int $characterId): string
    {
        return 'character:' . $this->characterRepository()->getByPair($gameId, $characterId)->getId();
    }

    /**
     * Расчёт дистанции по сцене.
     *
     * @return GameStrikeSceneConditions Сервис.
     */
    private function sceneConditions(): GameStrikeSceneConditions
    {
        $gateway = $this->gateway();
        $placement = $this->factory()->createPlacement($this->gameApplication()->getLocator());

        return new GameStrikeSceneConditions(
            new GameBattleRepository($gateway),
            new GameSceneRepository($gateway),
            new GamePieceRepository($gateway),
            new GameSceneElementRepository($gateway),
            new GameSceneBoardRepository($gateway),
            new GameSceneEnclosureRepository($gateway),
            $this->factory()->createRosterEntry($this->gameApplication()->getLocator()),
            new GameStrikeSceneGeometry(),
            $placement,
            new GameStrikeLineOfSight($placement, new SceneGeometry(new SceneContour())),
        );
    }

    /**
     * Запись игры.
     *
     * @param int $gameId Игра.
     *
     * @return GameRecord Игра.
     */
    private function game(int $gameId): GameRecord
    {
        return (new GameRepository($this->gateway()))->getById($gameId);
    }

    /**
     * Дистанция заклинания по сцене.
     *
     * @return GameSpellSceneDistance Сервис.
     */
    private function spellSceneDistance(): GameSpellSceneDistance
    {
        return new GameSpellSceneDistance($this->sceneConditions(), new GameSpellCastDistance());
    }

    /**
     * Площадь заклинания по сцене.
     *
     * @return GameSpellSceneArea Сервис.
     */
    private function spellSceneArea(): GameSpellSceneArea
    {
        return new GameSpellSceneArea(
            $this->sceneConditions(),
            new GameSpellAreaGeometry(new GameMovementSectors()),
            new GameSpellAreaSize(),
            $this->factory()->createRosterEntry($this->gameApplication()->getLocator()),
            new SceneUnits(),
        );
    }

    /**
     * Разбор строки удара с клиентской дистанцией.
     *
     * @param int $characterId Атакующий.
     * @param int $npcId Цель.
     * @param bool $override Флаг ручной дистанции.
     *
     * @return array<string, mixed> Разбор.
     */
    private function sceneStrikeParsed(int $characterId, int $npcId, bool $override = false): array
    {
        return [
            'actor' => ['type' => 'character', 'id' => $characterId],
            'context' => [
                'strikes' => [
                    [
                        'target' => ['type' => 'npc', 'id' => $npcId],
                        'conditions' => [
                            'distance' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]],
                            'cover' => ['base' => 0, 'size' => 0],
                            'flank' => false,
                            'turn' => false,
                        ],
                        'distanceOverride' => $override,
                    ],
                ],
            ],
        ];
    }

    /**
     * Фигуры сцены по ключу `actorKind:actorId`.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<string, GamePieceRecord> Фигуры.
     */
    private function pieceMap(int $sceneId): array
    {
        $pieces = [];
        foreach ($this->pieces($sceneId) as $piece) {
            $actorKind = $piece->getActorKind();
            $actorId = $piece->getActorId();
            if ($actorKind !== null && $actorId !== null) {
                $pieces[$actorKind . ':' . $actorId] = $piece;
            }
        }

        return $pieces;
    }

    /**
     * Фигуры сцены по id.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     */
    private function piecesById(int $sceneId): array
    {
        $pieces = [];
        foreach ($this->pieces($sceneId) as $piece) {
            $pieces[$piece->getId()] = $piece;
        }

        return $pieces;
    }

    /**
     * Все фигуры сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     */
    private function pieces(int $sceneId): array
    {
        return (new GamePieceRepository($this->gateway()))->findByScene($sceneId);
    }

    /**
     * Фигуры сцены как сервис.
     *
     * @return GameScenePieces Сервис.
     */
    private function scenePieces(): GameScenePieces
    {
        return $this->factory()->createPieces($this->gameApplication()->getLocator());
    }

    /**
     * Первое поле сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return int Поле.
     */
    private function sceneBoard(int $sceneId): int
    {
        return $this->factory()->createDetail($this->gameApplication()->getLocator())
            ->load($this->actor(), $sceneId)
            ->getBoards()[0]
            ->getId();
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
        return (new GameSceneRepository($this->gateway()))->getById($sceneId)->getStatus();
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
        return (new GameSceneRepository($this->gateway()))->getById($sceneId)->getStateVersion();
    }

    /**
     * Строка боя.
     *
     * @param int $battleId Бой.
     *
     * @return GameBattleRecord Бой.
     */
    private function battle(int $battleId): GameBattleRecord
    {
        $battle = $this->battleRepository()->find($battleId);
        self::assertNotNull($battle);

        return $battle;
    }

    /**
     * Репозиторий боёв.
     *
     * @return GameBattleRepository Репозиторий.
     */
    private function battleRepository(): GameBattleRepository
    {
        return new GameBattleRepository($this->gateway());
    }

    /**
     * Репозиторий персонажей игры.
     *
     * @return GameCharacterRepository Репозиторий.
     */
    private function characterRepository(): GameCharacterRepository
    {
        return new GameCharacterRepository($this->gateway());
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

    /**
     * Action.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor($this->actor());

        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
