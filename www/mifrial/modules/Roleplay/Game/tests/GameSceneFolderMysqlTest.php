<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Dto\NewGameMember;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use Mifrial\Roleplay\Scene\Schema\SceneSchema;
use Mifrial\Roleplay\Scene\Table\SceneBoardTable;
use Mifrial\Roleplay\Scene\Table\SceneLocationTable;
use PHPUnit\Framework\TestCase;

/**
 * Папки сцен в MySQL: дерево, перенос, сброс и права.
 */
final class GameSceneFolderMysqlTest extends TestCase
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
        $this->setActor($this->ownerUserId, []);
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
     * Дерево пишется и читается; сцена по умолчанию без папки.
     *
     * @return void
     */
    public function testSaveAndReadTree(): void
    {
        $gameId = $this->prepareGame();
        $saved = $this->dispatch('game.saveSceneFolders', ['gameId' => $gameId, 'folders' => $this->tree()]);
        self::assertTrue($saved['success'], json_encode($saved));

        $read = $this->dispatch('game.getSceneFolders', ['gameId' => $gameId]);
        self::assertTrue($read['success'], json_encode($read));
        self::assertSame(['town', 'tavern'], array_column($read['data']['folders'], 'code'));
        self::assertSame(['', 'town'], array_column($read['data']['folders'], 'parentCode'));

        $sceneId = $this->createScene($gameId);
        $list = $this->listScenes($gameId);
        self::assertSame('', $this->sceneFolderCode($list, $sceneId));
    }

    /**
     * Перенос сцены в папку без смены версий и no-op повтор.
     *
     * @return void
     */
    public function testMoveSceneToFolder(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveSceneFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);
        $sceneId = $this->createScene($gameId);

        $moved = $this->dispatch('game.moveSceneToFolder', [
            'gameId' => $gameId,
            'sceneId' => $sceneId,
            'folderCode' => 'tavern',
        ]);
        self::assertTrue($moved['success'], json_encode($moved));
        self::assertSame('tavern', $moved['data']['folderCode']);
        self::assertSame('tavern', $this->sceneFolderCode($this->listScenes($gameId), $sceneId));

        $noop = $this->dispatch('game.moveSceneToFolder', [
            'gameId' => $gameId,
            'sceneId' => $sceneId,
            'folderCode' => 'tavern',
        ]);
        self::assertTrue($noop['success'], json_encode($noop));
        self::assertSame('tavern', $noop['data']['folderCode']);

        $invalid = $this->dispatch('game.moveSceneToFolder', [
            'gameId' => $gameId,
            'sceneId' => $sceneId,
            'folderCode' => 'нет',
        ]);
        self::assertSame('INVALID_PARAMS', $invalid['error']['code'] ?? null);
    }

    /**
     * Удаление папки возвращает сцену в корень, но не удаляет сцену.
     *
     * @return void
     */
    public function testRemovingFolderKeepsScene(): void
    {
        $gameId = $this->prepareGame();
        self::assertTrue($this->dispatch('game.saveSceneFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['success']);
        $sceneId = $this->createScene($gameId);
        self::assertTrue($this->dispatch('game.moveSceneToFolder', [
            'gameId' => $gameId,
            'sceneId' => $sceneId,
            'folderCode' => 'tavern',
        ])['success']);

        self::assertTrue($this->dispatch('game.saveSceneFolders', [
            'gameId' => $gameId,
            'folders' => [$this->tree()[0]],
        ])['success']);

        $list = $this->listScenes($gameId);
        self::assertSame('', $this->sceneFolderCode($list, $sceneId));
        self::assertCount(1, $list['scenes']);
    }

    /**
     * Игрок не может менять структуру; битое дерево — INVALID_PARAMS.
     *
     * @return void
     */
    public function testPermissionsAndInvalidTree(): void
    {
        $gameId = $this->prepareGame();
        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'pl-scene-folder', 'name' => 'Pl']);
        $this->gameFacade()->addMember(NewGameMember::fromNormalized([
            'gameId' => $gameId,
            'userId' => $playerId,
            'role' => 'player',
        ]));

        $this->setActor($playerId, []);
        self::assertSame('AUTH_DENIED', $this->dispatch('game.saveSceneFolders', [
            'gameId' => $gameId,
            'folders' => $this->tree(),
        ])['error']['code'] ?? null);

        $this->setActor($this->ownerUserId, []);
        self::assertSame('INVALID_PARAMS', $this->dispatch('game.saveSceneFolders', [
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
     * Сцена игры.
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
        self::assertTrue($copied['success'], json_encode($copied));

        return $copied['data']['id'];
    }

    /**
     * Сцены игры.
     *
     * @param int $gameId Игра.
     *
     * @return array<string, mixed> Список.
     */
    private function listScenes(int $gameId): array
    {
        $response = $this->dispatch('game.sceneList', ['gameId' => $gameId]);
        self::assertTrue($response['success'], json_encode($response));

        return $response['data'];
    }

    /**
     * Код папки сцены из списка.
     *
     * @param array<string, mixed> $list Список.
     * @param int $sceneId Сцена.
     *
     * @return string Код папки.
     */
    private function sceneFolderCode(array $list, int $sceneId): string
    {
        foreach ($list['scenes'] as $scene) {
            if ($scene['id'] === $sceneId) {
                return $scene['folderCode'];
            }
        }

        self::fail('Сцена не найдена в списке');
    }

    /**
     * Локация с одним полем.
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
     * @param string $status Статус.
     *
     * @return int Игра.
     */
    private function prepareGame(string $status = 'in_process'): int
    {
        $world = $this->addWorldWithRevision('scene-folder-world');
        $gameId = $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Scene Folder Tale',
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

    /**
     * Создаёт или обновляет таблицы локаций.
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
