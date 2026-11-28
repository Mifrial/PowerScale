<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneTable;

/**
 * Строки `game_scene`: сцены игры.
 */
final class GameSceneRepository
{
    private readonly IOpenedRecords $sceneRecords;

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
        $this->sceneRecords = $smartTableGateway->open(GameSceneTable::class)->records();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Вставляет сцену.
     *
     * @param int $gameId Игра.
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return int Id.
     *
     * @throws GameInvalidException Если строка недопустима.
     */
    public function add(int $gameId, array $fields): int
    {
        return $this->errors->insert(
            $this->sceneRecords,
            ['game_id' => $gameId] + $fields,
            'Game scene row is invalid',
        );
    }

    /**
     * Сцена по id.
     *
     * @param int $sceneId Id.
     *
     * @return GameSceneRecord Сцена.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если строка битая.
     */
    public function getById(int $sceneId): GameSceneRecord
    {
        $row = $this->sceneRecords->getById($sceneId);
        if ($row === null) {
            throw new GameNotFoundException('Game scene was not found');
        }

        return GameSceneRecord::fromNormalized($row);
    }

    /**
     * Сцены игры в порядке создания.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameSceneRecord> Сцены.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByGame(int $gameId): array
    {
        $listResult = $this->errors->list(
            $this->sceneRecords,
            ListQuery::fromOptions([
                'filter' => ['=game_id' => $gameId],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GameSceneRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Пишет поля сцены.
     *
     * @param int $sceneId Id.
     * @param array<string, mixed> $fields Поля.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function update(int $sceneId, array $fields): void
    {
        $this->errors->updateById($this->sceneRecords, $sceneId, $fields, 'Game scene field is invalid');
    }
}
