<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneBoardTable;

/**
 * Строки `game_scene_board`: поля игровой сцены.
 */
final class GameSceneBoardRepository
{
    private readonly IOpenedRecords $boardRecords;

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
        $this->boardRecords = $smartTableGateway->open(GameSceneBoardTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Поля сцены в порядке отображения.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<int, GameSceneBoardRecord> Поля.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByScene(int $sceneId): array
    {
        $listResult = $this->errors->list(
            $this->boardRecords,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId],
                'sort' => ['sort_order' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene board query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameSceneBoardRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Вставляет поле.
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
            $this->boardRecords,
            ['scene_id' => $sceneId] + $fields,
            'Game scene board is invalid',
        );
    }

    /**
     * Пишет поля поля.
     *
     * @param int $boardId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function update(int $boardId, array $fields): void
    {
        $this->errors->updateById($this->boardRecords, $boardId, $fields, 'Game scene board field is invalid');
    }

    /**
     * Удаляет поле.
     *
     * @param int $boardId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function delete(int $boardId): void
    {
        $this->errors->deleteById($this->boardRecords, $boardId, 'Game scene board is referenced');
    }
}
