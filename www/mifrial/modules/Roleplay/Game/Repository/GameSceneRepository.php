<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GameSceneTable;

/**
 * Строки `game_scene`: сцены игры.
 */
final class GameSceneRepository
{
    private readonly IOpenedRecords $sceneRecords;

    private readonly IConditionalOpenedRecords $conditionalSceneRecords;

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
        $openedTable = $smartTableGateway->open(GameSceneTable::class);
        $this->sceneRecords = $openedTable->records();
        $this->conditionalSceneRecords = $openedTable->conditionalRecords();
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
     * Текущая сцена игры.
     *
     * @param int $gameId Игра.
     *
     * @return GameSceneRecord|null Сцена или null.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findCurrent(int $gameId): ?GameSceneRecord
    {
        $listResult = $this->errors->list(
            $this->sceneRecords,
            ListQuery::fromOptions([
                'filter' => ['=game_id' => $gameId, '=is_current' => true],
                'sort' => ['id' => 'asc'],
                'limit' => 1,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game scene query is invalid',
        );
        foreach ($listResult->rows() as $row) {
            return GameSceneRecord::fromNormalized($row);
        }

        return null;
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

    /**
     * Снимает `is_current` со всех сцен игры.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function clearCurrent(int $gameId): void
    {
        foreach ($this->findByGame($gameId) as $scene) {
            if ($scene->isCurrent()) {
                $this->update($scene->getId(), ['is_current' => false]);
            }
        }
    }

    /**
     * Помечает сцену текущей без смены версий.
     *
     * @param int $sceneId Сцена.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле недопустимо.
     */
    public function markCurrent(int $sceneId): void
    {
        $this->update($sceneId, ['is_current' => true]);
    }

    /**
     * Переносит сцену в папку без смены версий.
     *
     * @param int $sceneId Сцена.
     * @param string $folderCode Код папки или '' для корня.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если поле недопустимо.
     * @throws GameNotFoundException Если сцены нет.
     */
    public function setFolder(int $sceneId, string $folderCode): GameSceneRecord
    {
        $this->update($sceneId, ['folder_code' => $folderCode]);

        return $this->getById($sceneId);
    }

    /**
     * Поднимает `state_version`, если клиент загрузил актуальную.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<string, mixed> $fields Прочие поля строки.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameSceneConflictException Если версия состояния устарела.
     * @throws GameInvalidException Если поле недопустимо.
     * @throws GameNotFoundException Если сцены нет.
     */
    public function advanceState(int $sceneId, int $expectedStateVersion, array $fields): GameSceneRecord
    {
        try {
            $updated = $this->conditionalSceneRecords->updateConditional(
                $sceneId,
                new ConditionalCas('state_version', $expectedStateVersion),
                $fields + ['updated_at' => DateTime::now()],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('Game scene field is invalid', $exception);
        }

        $current = $this->getById($sceneId);
        if ($updated) {
            return $current;
        }

        throw new GameSceneConflictException(
            $current->getGeometryVersion(),
            $current->getStateVersion(),
        );
    }
}
