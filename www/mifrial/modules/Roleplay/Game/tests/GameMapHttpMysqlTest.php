<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Map\Repository\MapRepository;
use Mifrial\Roleplay\Map\Schema\MapSchema;
use Mifrial\Roleplay\Map\Table\MapTable;
use PHPUnit\Framework\TestCase;

/**
 * Набор карт игры: доступ, текущая карта, права и битые строки.
 */
final class GameMapHttpMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    /**
     * MySQL, схема карт и контекст запроса.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $this->installMapTables();
        $requestContext = $this->gameApplication()
            ->getLocator()
            ->get(IKernelContainer::class)
            ->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
        $this->setActor($this->ownerUserId);
    }

    /**
     * Снимает таблицы карт, чтобы не мешать следующему классу.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $gateway = $this->smartTableGateway;
        if (!$gateway instanceof ISmartTableGateway) {
            return;
        }

        foreach (array_reverse(MapSchema::getTableClasses()) as $tableClass) {
            $schema = $gateway->open($tableClass)->schema();
            if ($schema->exists()) {
                $schema->deleteTable();
            }
        }
    }

    /**
     * Первая карта становится текущей, смена текущей снимает флаг у остальных.
     *
     * @return void
     */
    public function testAddMakesFirstCurrentAndSwitchKeepsOne(): void
    {
        $gameId = $this->createGame();
        $first = $this->createMap($this->ownerUserId, 'First');
        $second = $this->createMap($this->ownerUserId, 'Second');

        $added = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $first]);
        self::assertTrue($added['success']);
        self::assertTrue($added['data']['maps'][0]['isCurrent']);

        $added = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $second]);
        self::assertTrue($added['success']);
        self::assertCount(2, $added['data']['maps']);
        $rows = $added['data']['maps'];
        self::assertTrue($rows[0]['isCurrent']);
        self::assertFalse($rows[1]['isCurrent']);

        $switched = $this->dispatch('game.worldMapUpdate', [
            'gameId' => $gameId,
            'worldMapId' => $rows[1]['id'],
            'isCurrent' => true,
        ]);
        self::assertTrue($switched['success']);
        $current = array_values(array_filter(
            $switched['data']['maps'],
            static fn (array $row): bool => $row['isCurrent'] === true,
        ));
        self::assertCount(1, $current);
        self::assertSame($rows[1]['id'], $current[0]['id']);
    }

    /**
     * Скрытая строка не видна игроку, но видна ведущему и не может быть текущей.
     *
     * @return void
     */
    public function testHiddenRowIsInvisibleToPlayer(): void
    {
        $gameId = $this->createGame();
        $opened = $this->createMap($this->ownerUserId, 'Opened');
        $hidden = $this->createMap($this->ownerUserId, 'Hidden');
        $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $opened]);
        $hiddenRow = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $hidden]);
        $hiddenId = $hiddenRow['data']['maps'][1]['id'];

        $updated = $this->dispatch('game.worldMapUpdate', [
            'gameId' => $gameId,
            'worldMapId' => $hiddenId,
            'visibility' => 'gm',
        ]);
        self::assertTrue($updated['success']);

        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'player', 'name' => 'Player']);
        $this->setActor($playerId);
        $list = $this->dispatch('game.worldMapList', ['gameId' => $gameId]);
        self::assertTrue($list['success']);
        self::assertCount(1, $list['data']['maps']);
        self::assertFalse($list['data']['canManage']);

        $denied = $this->dispatch('game.worldMapGet', ['gameId' => $gameId, 'worldMapId' => $hiddenId]);
        self::assertFalse($denied['success']);
        self::assertSame('GAME_NOT_FOUND', $denied['error']['code']);

        $this->setActor($this->ownerUserId);
        $invalidCurrent = $this->dispatch('game.worldMapUpdate', [
            'gameId' => $gameId,
            'worldMapId' => $hiddenId,
            'isCurrent' => true,
        ]);
        self::assertFalse($invalidCurrent['success']);
        self::assertSame('GAME_INVALID', $invalidCurrent['error']['code']);
    }

    /**
     * Снимок открытой карты доступен игроку только на чтение.
     *
     * @return void
     */
    public function testPlayerReadsOpenedSnapshotWithoutEditing(): void
    {
        $gameId = $this->createGame();
        $mapId = $this->createMap($this->ownerUserId, 'Opened');
        $added = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $mapId]);
        $rowId = $added['data']['maps'][0]['id'];

        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'reader', 'name' => 'Reader']);
        $this->setActor($playerId);
        $snapshot = $this->dispatch('game.worldMapGet', ['gameId' => $gameId, 'worldMapId' => $rowId]);
        self::assertTrue($snapshot['success']);
        self::assertSame($mapId, $snapshot['data']['map']['id']);
        self::assertFalse($snapshot['data']['map']['canEdit']);
    }

    /**
     * Дубликат, чужая карта и удаление текущей обрабатываются предсказуемо.
     *
     * @return void
     */
    public function testDuplicateForeignAndCurrentRemoval(): void
    {
        $gameId = $this->createGame();
        $first = $this->createMap($this->ownerUserId, 'First');
        $second = $this->createMap($this->ownerUserId, 'Second');
        $added = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $first]);
        $firstRow = $added['data']['maps'][0]['id'];
        $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $second]);

        $duplicate = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $first]);
        self::assertFalse($duplicate['success']);
        self::assertSame('GAME_INVALID', $duplicate['error']['code']);

        $foreignOwner = $this->gameUserAccounts()->addFromInput(['login' => 'foreign', 'name' => 'Foreign']);
        $foreignMap = $this->createMap($foreignOwner, 'Foreign map');
        $foreign = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $foreignMap]);
        self::assertFalse($foreign['success']);
        self::assertSame('GAME_INVALID', $foreign['error']['code']);

        $removed = $this->dispatch('game.worldMapRemove', ['gameId' => $gameId, 'worldMapId' => $firstRow]);
        self::assertTrue($removed['success']);
        self::assertCount(1, $removed['data']['maps']);
        self::assertTrue($removed['data']['maps'][0]['isCurrent']);
    }

    /**
     * Удалённая авторская карта остаётся битой строкой только у ведущего.
     *
     * @return void
     */
    public function testDeletedSourceIsBrokenForMasterOnly(): void
    {
        $gameId = $this->createGame();
        $mapId = $this->createMap($this->ownerUserId, 'Doomed');
        $added = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $mapId]);
        self::assertTrue($added['success']);

        $this->gateway()->open(MapTable::class)->records()->delete($mapId);

        $ownerList = $this->dispatch('game.worldMapList', ['gameId' => $gameId]);
        self::assertTrue($ownerList['success']);
        self::assertCount(1, $ownerList['data']['maps']);
        self::assertTrue($ownerList['data']['maps'][0]['isBroken']);
        self::assertNull($ownerList['data']['maps'][0]['map']);

        $playerId = $this->gameUserAccounts()->addFromInput(['login' => 'nobody', 'name' => 'Nobody']);
        $this->setActor($playerId);
        $playerList = $this->dispatch('game.worldMapList', ['gameId' => $gameId]);
        self::assertTrue($playerList['success']);
        self::assertSame([], $playerList['data']['maps']);
    }

    /**
     * Папки набора сохраняются, переносят строки и чистят код удалённой папки.
     *
     * @return void
     */
    public function testMapFoldersMoveAndResetFolders(): void
    {
        $gameId = $this->createGame();
        $first = $this->createMap($this->ownerUserId, 'First');
        $second = $this->createMap($this->ownerUserId, 'Second');
        $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $first]);
        $bothAdded = $this->dispatch('game.worldMapAdd', ['gameId' => $gameId, 'mapId' => $second]);
        $secondRowId = $bothAdded['data']['maps'][1]['id'];

        $saved = $this->dispatch('game.saveMapFolders', [
            'gameId' => $gameId,
            'folders' => [[
                'code' => 'North',
                'name' => 'Север',
                'description' => '',
                'parentCode' => '',
                'sortOrder' => 0,
                'icon' => '',
            ]],
        ]);
        self::assertTrue($saved['success']);

        $folders = $this->dispatch('game.getMapFolders', ['gameId' => $gameId]);
        self::assertTrue($folders['success']);
        self::assertSame('north', $folders['data']['folders'][0]['code']);

        $moved = $this->dispatch('game.moveMapToFolder', [
            'gameId' => $gameId,
            'worldMapId' => $secondRowId,
            'folderCode' => 'north',
        ]);
        self::assertTrue($moved['success']);
        self::assertSame('north', $moved['data']['folderCode']);

        $list = $this->dispatch('game.worldMapList', ['gameId' => $gameId]);
        $movedRow = array_values(array_filter(
            $list['data']['maps'],
            static fn (array $row): bool => $row['id'] === $secondRowId,
        ));
        self::assertSame('north', $movedRow[0]['folderCode']);

        $this->dispatch('game.saveMapFolders', ['gameId' => $gameId, 'folders' => []]);
        $after = $this->dispatch('game.worldMapList', ['gameId' => $gameId]);
        $resetRow = array_values(array_filter(
            $after['data']['maps'],
            static fn (array $row): bool => $row['id'] === $secondRowId,
        ));
        self::assertSame('', $resetRow[0]['folderCode']);
    }

    /**
     * Создаёт игру в открытом мире.
     *
     * @return int Id.
     */
    private function createGame(): int
    {
        $world = $this->addWorldWithRevision('game-map');

        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Map game',
            'status' => 'in_process',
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
     * Создаёт авторскую карту.
     *
     * @param int $ownerId Владелец.
     * @param string $name Имя.
     *
     * @return int Id.
     */
    private function createMap(int $ownerId, string $name): int
    {
        return (new MapRepository($this->gateway()->open(MapTable::class)->records()))
            ->add($ownerId, $name, '', 'private', 50);
    }

    /**
     * Актор запроса.
     *
     * @param int $userId Пользователь.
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
     * Устанавливает таблицы карт.
     *
     * @return void
     */
    private function installMapTables(): void
    {
        $gateway = $this->gateway();
        foreach (MapSchema::getTableClasses() as $tableClass) {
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
