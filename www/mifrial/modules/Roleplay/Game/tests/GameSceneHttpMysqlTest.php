<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Table\GamePieceTable;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * HTTP-маршруты игровой сцены: чтения, записи, версии и права.
 */
final class GameSceneHttpMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL, схема локаций и контекст запроса.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $this->installSceneTables();
        $requestContext = $this->gameApplication()
            ->getLocator()
            ->get(IKernelContainer::class)
            ->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
        $this->setActor($this->ownerUserId);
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
     * Копия, чтения, сохранение и конфликт версии геометрии.
     *
     * @return void
     */
    public function testCopyReadSaveAndGeometryConflict(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $locationId = $this->createLocation();

        $copied = $this->dispatch('game.sceneCopy', [
            'gameId' => $gameId,
            'locationId' => $locationId,
            'name' => 'Mill copy',
        ]);
        self::assertTrue($copied['success']);
        self::assertSame('draft', $copied['data']['status']);
        self::assertSame(1, $copied['data']['geometryVersion']);
        self::assertSame('Mill copy', $copied['data']['name']);
        $sceneId = $copied['data']['id'];
        $board = $copied['data']['boards'][0];

        $geometry = $this->dispatch('game.sceneGetGeometry', ['sceneId' => $sceneId]);
        self::assertTrue($geometry['success']);
        self::assertSame($sceneId, $geometry['data']['id']);
        self::assertSame('Mill copy', $geometry['data']['name']);
        self::assertTrue($geometry['data']['canEdit']);

        $state = $this->dispatch('game.sceneGetState', ['sceneId' => $sceneId]);
        self::assertSame('draft', $state['data']['status']);
        self::assertSame(1, $state['data']['stateVersion']);
        self::assertFalse($state['data']['isCurrent']);
        self::assertTrue($state['data']['canEdit']);

        $saved = $this->dispatch('game.sceneSave', [
            'sceneId' => $sceneId,
            'expectedGeometryVersion' => 1,
            'scene' => [
                'name' => 'Mill copy',
                'description' => '',
                'resolution' => 64,
                'boards' => [[
                    'id' => $board['id'],
                    'name' => $board['name'],
                    'boundWidth' => $board['boundWidth'],
                    'boundHeight' => $board['boundHeight'],
                ]],
                'elements' => [],
                'enclosures' => [],
            ],
        ]);
        self::assertTrue($saved['success']);
        self::assertSame(2, $saved['data']['geometryVersion']);

        $stale = $this->dispatch('game.sceneSave', [
            'sceneId' => $sceneId,
            'expectedGeometryVersion' => 1,
            'scene' => [
                'name' => 'Mill copy',
                'description' => '',
                'resolution' => 64,
                'boards' => [[
                    'id' => $board['id'],
                    'name' => $board['name'],
                    'boundWidth' => $board['boundWidth'],
                    'boundHeight' => $board['boundHeight'],
                ]],
                'elements' => [],
                'enclosures' => [],
            ],
        ]);
        self::assertFalse($stale['success']);
        self::assertSame('GAME_CONFLICT', $stale['error']['code']);
        self::assertSame(2, $stale['error']['details']['currentGeometryVersion']);
    }

    /**
     * Настройки сетки меняются CAS по версии состояния и видны в геометрии.
     *
     * @return void
     */
    public function testGridOptions(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $locationId = $this->createLocation();
        $copied = $this->dispatch('game.sceneCopy', [
            'gameId' => $gameId,
            'locationId' => $locationId,
        ]);
        self::assertTrue($copied['success']);
        $sceneId = $copied['data']['id'];
        self::assertTrue($copied['data']['showGrid']);
        self::assertTrue($copied['data']['snapToGrid']);

        $changed = $this->dispatch('game.sceneSetGridOptions', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'showGrid' => false,
            'snapToGrid' => false,
        ]);
        self::assertTrue($changed['success']);
        self::assertSame(2, $changed['data']['stateVersion']);
        self::assertFalse($changed['data']['showGrid']);

        $geometry = $this->dispatch('game.sceneGetGeometry', ['sceneId' => $sceneId]);
        self::assertFalse($geometry['data']['showGrid']);
        self::assertFalse($geometry['data']['snapToGrid']);

        $stale = $this->dispatch('game.sceneSetGridOptions', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'showGrid' => true,
            'snapToGrid' => true,
        ]);
        self::assertFalse($stale['success']);
        self::assertSame('GAME_CONFLICT', $stale['error']['code']);
    }

    /**
     * Фазы, текущая сцена, состав и фигуры через HTTP.
     *
     * @return void
     */
    public function testPhaseRosterAndPieces(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $npcId = $this->addNpc($gameId, 'Guard');

        $prepared = $this->dispatch('game.sceneSetPhase', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'phase' => 'preparing',
        ]);
        self::assertTrue($prepared['success']);
        self::assertSame('preparing', $prepared['data']['status']);
        self::assertSame(2, $prepared['data']['stateVersion']);

        $current = $this->dispatch('game.sceneSetCurrent', ['sceneId' => $sceneId]);
        self::assertTrue($current['success']);
        self::assertTrue($current['data']['isCurrent']);
        self::assertSame(2, $this->dispatch('game.sceneGetState', [
            'sceneId' => $sceneId,
        ])['data']['stateVersion']);

        $scenes = $this->dispatch('game.sceneList', ['gameId' => $gameId]);
        self::assertTrue($scenes['success']);
        self::assertCount(1, $scenes['data']['scenes']);
        self::assertSame($sceneId, $scenes['data']['scenes'][0]['id']);
        self::assertTrue($scenes['data']['scenes'][0]['isCurrent']);

        $roster = $this->dispatch('game.sceneSetRoster', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'roster' => [['kind' => 'npc', 'id' => $npcId]],
        ]);
        self::assertTrue($roster['success']);
        self::assertSame(3, $roster['data']['stateVersion']);
        self::assertCount(1, $roster['data']['roster']);
        self::assertSame('npc', $roster['data']['roster'][0]['pieceKind']);
        self::assertSame('Guard', $roster['data']['roster'][0]['label']);
        self::assertFalse($roster['data']['roster'][0]['isPlaced']);
        self::assertSame('ellipse', $roster['data']['roster'][0]['base']['shape']);
        self::assertSame(64, $roster['data']['roster'][0]['base']['width']);
        self::assertSame(32, $roster['data']['roster'][0]['radius']);
        self::assertSame(16, $roster['data']['roster'][0]['clearanceRadius']);

        $added = $this->dispatch('game.sceneAddPiece', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 3,
            'pieceKind' => 'object',
            'label' => 'Cart',
        ]);
        self::assertTrue($added['success']);
        self::assertSame(4, $added['data']['stateVersion']);
        $piece = $added['data']['piece'];
        self::assertSame('object', $piece['pieceKind']);
        self::assertSame('Cart', $piece['label']);
        self::assertTrue($piece['canMove']);

        $pieces = $this->dispatch('game.sceneGetPieces', ['sceneId' => $sceneId]);
        self::assertTrue($pieces['success']);
        self::assertCount(2, $pieces['data']['pieces']);

        $byId = $this->dispatch('game.sceneGetPieces', [
            'sceneId' => $sceneId,
            'ids' => [$piece['id']],
        ]);
        self::assertCount(1, $byId['data']['pieces']);
        self::assertSame($piece['id'], $byId['data']['pieces'][0]['id']);

        $boardId = $this->sceneBoard($sceneId);
        $moved = $this->dispatch('game.sceneMovePiece', [
            'pieceId' => $piece['id'],
            'expectedPieceVersion' => 1,
            'boardId' => $boardId,
            'x' => 100,
            'y' => 120,
            'facing' => 90,
        ]);
        self::assertTrue($moved['success']);
        self::assertSame(2, $moved['data']['piece']['version']);
        self::assertSame([100, 120, 90], [
            $moved['data']['piece']['x'],
            $moved['data']['piece']['y'],
            $moved['data']['piece']['facing'],
        ]);
        self::assertTrue($moved['data']['piece']['isPlaced']);

        $hidden = $this->dispatch('game.sceneSetPieceVisibility', [
            'pieceId' => $piece['id'],
            'expectedPieceVersion' => 2,
            'isHidden' => true,
        ]);
        self::assertTrue($hidden['success']);
        self::assertTrue($hidden['data']['piece']['isHidden']);
        self::assertSame(3, $hidden['data']['piece']['version']);

        $visible = $this->dispatch('game.sceneGetPieces', ['sceneId' => $sceneId]);
        self::assertCount(2, $visible['data']['pieces']);

        $removed = $this->dispatch('game.sceneRemovePiece', [
            'pieceId' => $piece['id'],
            'expectedStateVersion' => 4,
        ]);
        self::assertTrue($removed['success']);
        self::assertSame(5, $removed['data']['stateVersion']);
        self::assertCount(1, $this->dispatch('game.sceneGetPieces', [
            'sceneId' => $sceneId,
        ])['data']['pieces']);
    }

    /**
     * Политика сцены меняется CAS и видна в геометрии.
     *
     * @return void
     */
    public function testPolicySwitch(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);

        $changed = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'policy' => 'assisted',
        ]);
        self::assertTrue($changed['success']);
        self::assertSame(2, $changed['data']['stateVersion']);
        self::assertSame('assisted', $changed['data']['battlegroundPolicy']);
        self::assertSame('assisted', $this->dispatch('game.sceneGetGeometry', [
            'sceneId' => $sceneId,
        ])['data']['battlegroundPolicy']);

        $stale = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'policy' => 'freeform',
        ]);
        self::assertFalse($stale['success']);
        self::assertSame('GAME_CONFLICT', $stale['error']['code']);

        $invalid = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'policy' => 'sandbox',
        ]);
        self::assertFalse($invalid['success']);
        self::assertSame('GAME_INVALID', $invalid['error']['code']);

        $back = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'policy' => 'freeform',
        ]);
        self::assertTrue($back['success']);
        self::assertSame('freeform', $back['data']['battlegroundPolicy']);

        $playerId = $this->player('player');
        $this->setActor($playerId);
        $denied = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 3,
            'policy' => 'assisted',
        ]);
        self::assertFalse($denied['success']);
        self::assertSame('AUTH_DENIED', $denied['error']['code']);
    }

    /**
     * Политику assisted не включают, если фигура стоит вне поля.
     *
     * @return void
     */
    public function testPolicyRejectsPlacementConflicts(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $added = $this->dispatch('game.sceneAddPiece', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'pieceKind' => 'object',
            'label' => 'Cart',
        ]);
        self::assertTrue($added['success']);
        $pieceId = $added['data']['piece']['id'];
        $boardId = $this->sceneBoard($sceneId);
        $moved = $this->dispatch('game.sceneMovePiece', [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => 1,
            'boardId' => $boardId,
            'x' => 100,
            'y' => 120,
        ]);
        self::assertTrue($moved['success']);

        $this->gateway()->open(GamePieceTable::class)->records()->update($pieceId, [
            'x' => 630,
            'y' => 120,
        ]);

        $blocked = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'policy' => 'assisted',
        ]);
        self::assertFalse($blocked['success']);
        self::assertSame('GAME_SCENE_POLICY_CONFLICT', $blocked['error']['code']);
        self::assertSame('out_of_board', $blocked['error']['details']['conflicts'][0]['code']);
        self::assertSame($pieceId, $blocked['error']['details']['conflicts'][0]['pieceId']);
        self::assertSame('freeform', $this->dispatch('game.sceneGetGeometry', [
            'sceneId' => $sceneId,
        ])['data']['battlegroundPolicy']);

        $back = $this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'policy' => 'freeform',
        ]);
        self::assertTrue($back['success']);
    }

    /**
     * В assisted active обычный перенос запрещён, ведущий переносит с override.
     *
     * @return void
     */
    public function testAssistedMoveRequiresMasterOverride(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $added = $this->dispatch('game.sceneAddPiece', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'pieceKind' => 'object',
            'label' => 'Cart',
        ]);
        self::assertTrue($added['success']);
        $pieceId = $added['data']['piece']['id'];
        self::assertTrue($this->dispatch('game.sceneSetPhase', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 2,
            'phase' => 'preparing',
        ])['success']);
        self::assertTrue($this->dispatch('game.sceneSetPhase', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 3,
            'phase' => 'active',
        ])['success']);
        self::assertTrue($this->dispatch('game.sceneSetPolicy', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 4,
            'policy' => 'assisted',
        ])['success']);

        $boardId = $this->sceneBoard($sceneId);
        $denied = $this->dispatch('game.sceneMovePiece', [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => 1,
            'boardId' => $boardId,
            'x' => 100,
            'y' => 120,
        ]);
        self::assertFalse($denied['success']);
        self::assertSame('GAME_INVALID', $denied['error']['code']);

        $moved = $this->dispatch('game.sceneMovePiece', [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => 1,
            'boardId' => $boardId,
            'x' => 100,
            'y' => 120,
            'override' => true,
        ]);
        self::assertTrue($moved['success']);
        self::assertSame([100, 120], [$moved['data']['piece']['x'], $moved['data']['piece']['y']]);

        $playerId = $this->player('player');
        $this->setActor($playerId);
        $forbidden = $this->dispatch('game.sceneMovePiece', [
            'pieceId' => $pieceId,
            'expectedPieceVersion' => 2,
            'boardId' => $boardId,
            'x' => 120,
            'y' => 140,
            'override' => true,
        ]);
        self::assertFalse($forbidden['success']);
        self::assertSame('AUTH_DENIED', $forbidden['error']['code']);
    }

    /**
     * Игрок и гость не правят сцену, а без актора запрос отклоняется.
     *
     * @return void
     */
    public function testPlayerCannotEditScene(): void
    {
        $world = $this->addWorldWithRevision('scene-http');
        $gameId = $this->createGame($world->getId());
        $sceneId = $this->createScene($gameId);
        $playerId = $this->player('player');

        $this->setActor($playerId);
        $denied = $this->dispatch('game.sceneSetPhase', [
            'sceneId' => $sceneId,
            'expectedStateVersion' => 1,
            'phase' => 'preparing',
        ]);
        self::assertFalse($denied['success']);
        self::assertSame('AUTH_DENIED', $denied['error']['code']);

        self::assertTrue($this->dispatch('game.sceneGetGeometry', [
            'sceneId' => $sceneId,
        ])['success']);
        self::assertFalse($this->dispatch('game.sceneGetGeometry', [
            'sceneId' => $sceneId,
        ])['data']['canEdit']);

        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(null);
        $anonymous = $this->dispatch('game.sceneGetGeometry', ['sceneId' => $sceneId]);
        self::assertFalse($anonymous['success']);
        self::assertSame('AUTH_REQUIRED', $anonymous['error']['code']);
    }

    /**
     * Локация-источник с одним полем.
     *
     * @return int Id локации.
     */
    private function createLocation(): int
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

        return $locationId;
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
        $copied = $this->dispatch('game.sceneCopy', [
            'gameId' => $gameId,
            'locationId' => $this->createLocation(),
        ]);
        self::assertTrue($copied['success']);

        return $copied['data']['id'];
    }

    /**
     * Поле сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return int Id поля.
     */
    private function sceneBoard(int $sceneId): int
    {
        $geometry = $this->dispatch('game.sceneGetGeometry', ['sceneId' => $sceneId]);
        self::assertTrue($geometry['success']);

        return $geometry['data']['boards'][0]['id'];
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
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     *
     * @return void
     */
    private function setActor(int $userId): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, [], false));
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
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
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
}
