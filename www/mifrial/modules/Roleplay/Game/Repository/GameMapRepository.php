<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameMapRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameMapTable;

/**
 * Строки `game_map`: набор карт игры.
 */
final class GameMapRepository
{
    private readonly IOpenedRecords $mapRecords;

    private readonly GameSceneRowErrors $errors;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(
        ISmartTableGateway $smartTableGateway,
    ) {
        $this->mapRecords = $smartTableGateway->open(GameMapTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Вставляет карту в набор.
     *
     * @param int $gameId Игра.
     * @param int $mapId Авторская карта.
     * @param string $visibility Видимость: all или gm.
     * @param bool $isCurrent Текущая карта.
     * @param int $sortOrder Порядок в наборе.
     * @param string $folderCode Папка набора или ''.
     *
     * @return int Id строки.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function add(
        int $gameId,
        int $mapId,
        string $visibility,
        bool $isCurrent,
        int $sortOrder,
        string $folderCode = '',
    ): int {
        return $this->errors->insert(
            $this->mapRecords,
            [
                'game_id' => $gameId,
                'map_id' => $mapId,
                'visibility' => $visibility,
                'is_current' => $isCurrent,
                'sort_order' => $sortOrder,
                'folder_code' => $folderCode,
            ],
            'Game map row is invalid',
        );
    }

    /**
     * Строка набора по id внутри игры.
     *
     * @param int $gameId Игра.
     * @param int $mapRowId Строка набора.
     *
     * @return GameMapRecord Строка.
     *
     * @throws GameNotFoundException Если строки нет или она чужая.
     * @throws GameInvalidException Если строка битая.
     */
    public function getById(int $gameId, int $mapRowId): GameMapRecord
    {
        $row = $this->mapRecords->getById($mapRowId);
        if ($row === null) {
            throw new GameNotFoundException('Game map was not found');
        }

        $record = GameMapRecord::fromNormalized($row);
        if ($record->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game map was not found');
        }

        return $record;
    }

    /**
     * Карты игры в порядке набора.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameMapRecord> Строки.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByGame(int $gameId): array
    {
        $listResult = $this->errors->list(
            $this->mapRecords,
            ListQuery::fromOptions([
                'filter' => ['=game_id' => $gameId],
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game map query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameMapRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Текущая карта игры.
     *
     * @param int $gameId Игра.
     *
     * @return GameMapRecord|null Строка или null.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findCurrent(int $gameId): ?GameMapRecord
    {
        foreach ($this->findByGame($gameId) as $record) {
            if ($record->isCurrent()) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Первая карта, открытая игрокам.
     *
     * @param int $gameId Игра.
     *
     * @return GameMapRecord|null Строка или null.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findFirstVisible(int $gameId): ?GameMapRecord
    {
        foreach ($this->findByGame($gameId) as $record) {
            if ($record->getVisibility() === 'all') {
                return $record;
            }
        }

        return null;
    }

    /**
     * Пишет поля строки.
     *
     * @param int $mapRowId Строка.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function update(int $mapRowId, array $fields): void
    {
        $this->errors->updateById(
            $this->mapRecords,
            $mapRowId,
            $fields + ['updated_at' => DateTime::now()],
            'Game map field is invalid',
        );
    }

    /**
     * Удаляет строку набора.
     *
     * @param int $mapRowId Строка.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function remove(int $mapRowId): void
    {
        $this->errors->deleteById($this->mapRecords, $mapRowId, 'Game map cannot be removed');
    }

    /**
     * Переносит строку в папку набора.
     *
     * @param int $mapRowId Строка.
     * @param string $folderCode Код папки или ''.
     *
     * @return GameMapRecord Обновлённая строка.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function setFolder(int $mapRowId, string $folderCode): GameMapRecord
    {
        $this->update($mapRowId, ['folder_code' => $folderCode]);
        $row = $this->mapRecords->getById($mapRowId);
        if ($row === null) {
            throw new GameNotFoundException('Game map was not found');
        }

        return GameMapRecord::fromNormalized($row);
    }

    /**
     * Снимает `is_current` со всех карт игры.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function clearCurrent(int $gameId): void
    {
        foreach ($this->findByGame($gameId) as $record) {
            if ($record->isCurrent()) {
                $this->update($record->getId(), ['is_current' => false]);
            }
        }
    }
}
