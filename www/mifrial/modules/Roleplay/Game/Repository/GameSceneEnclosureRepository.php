<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneEnclosureRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneEnclosureTable;

/**
 * Строки `game_scene_enclosure`: вложения полей игровой сцены.
 */
final class GameSceneEnclosureRepository
{
    private readonly IOpenedRecords $enclosureRecords;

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
        $this->enclosureRecords = $smartTableGateway->open(GameSceneEnclosureTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Вложения набора родительских полей.
     *
     * @param array<int, int> $parentBoardIds Id полей.
     *
     * @return array<int, GameSceneEnclosureRecord> Вложения.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByParentBoardIds(array $parentBoardIds): array
    {
        if ($parentBoardIds === []) {
            return [];
        }

        $listResult = $this->errors->list(
            $this->enclosureRecords,
            ListQuery::fromOptions([
                'filter' => ['=parent_board_id' => array_values($parentBoardIds)],
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene enclosure query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameSceneEnclosureRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Вложения сцены.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<int, GameSceneEnclosureRecord> Вложения.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByScene(int $sceneId): array
    {
        $listResult = $this->errors->list(
            $this->enclosureRecords,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId],
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene enclosure query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameSceneEnclosureRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Вставляет вложение.
     *
     * @param int $sceneId Сцена.
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function add(int $sceneId, array $fields): int
    {
        return $this->errors->insert(
            $this->enclosureRecords,
            ['scene_id' => $sceneId] + $fields,
            'Game scene enclosure is invalid',
        );
    }

    /**
     * Пишет вложение.
     *
     * @param int $enclosureId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function update(int $enclosureId, array $fields): void
    {
        $this->errors->updateById(
            $this->enclosureRecords,
            $enclosureId,
            $fields,
            'Game scene enclosure field is invalid',
        );
    }

    /**
     * Удаляет вложение.
     *
     * @param int $enclosureId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function delete(int $enclosureId): void
    {
        $this->errors->deleteById(
            $this->enclosureRecords,
            $enclosureId,
            'Game scene enclosure is referenced',
        );
    }
}
