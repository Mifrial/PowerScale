<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneElementTable;

/**
 * Строки `game_scene_element`: геометрия и декор поля игровой сцены.
 */
final class GameSceneElementRepository
{
    private readonly IOpenedRecords $elementRecords;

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
        $this->elementRecords = $smartTableGateway->open(GameSceneElementTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Элементы набора полей.
     *
     * @param array<int, int> $boardIds Id полей.
     *
     * @return array<int, GameSceneElementRecord> Элементы.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByBoardIds(array $boardIds): array
    {
        if ($boardIds === []) {
            return [];
        }

        $listResult = $this->errors->list(
            $this->elementRecords,
            ListQuery::fromOptions([
                'filter' => ['=board_id' => array_values($boardIds)],
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene element query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameSceneElementRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Вставляет элемент.
     *
     * @param int $boardId Поле.
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function add(int $boardId, array $fields): int
    {
        return $this->errors->insert(
            $this->elementRecords,
            ['board_id' => $boardId] + $fields,
            'Game scene element is invalid',
        );
    }

    /**
     * Пишет элемент.
     *
     * @param int $elementId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function update(int $elementId, array $fields): void
    {
        $this->errors->updateById(
            $this->elementRecords,
            $elementId,
            $fields,
            'Game scene element field is invalid',
        );
    }

    /**
     * Удаляет элемент.
     *
     * @param int $elementId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function delete(int $elementId): void
    {
        $this->errors->deleteById($this->elementRecords, $elementId, 'Game scene element is referenced');
    }
}
