<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Repository;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Field\FieldRequiredException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Service\GameSceneRowErrors;
use Mifrial\Roleplay\Game\Table\GamePieceTable;

/**
 * Строки `game_piece`: фигуры одной игровой сцены.
 */
final class GamePieceRepository
{
    private readonly IOpenedRecords $pieceRecords;

    private readonly IConditionalOpenedRecords $conditionalPieceRecords;

    private readonly GameSceneRowErrors $errors;

    /**
     * Создаёт репозиторий.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз ST.
     *
     * @return void
     */
    public function __construct(ISmartTableGateway $smartTableGateway)
    {
        $openedTable = $smartTableGateway->open(GamePieceTable::class);
        $this->pieceRecords = $openedTable->records();
        $this->conditionalPieceRecords = $openedTable->conditionalRecords();
        $this->errors = new GameSceneRowErrors();
    }

    /**
     * Фигуры сцены в порядке создания.
     *
     * @param int $sceneId Сцена.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     *
     * @throws GameInvalidException Если выборка недопустима.
     */
    public function findByScene(int $sceneId): array
    {
        $listResult = $this->errors->list(
            $this->pieceRecords,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game piece query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GamePieceRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Фигуры сцены по списку id.
     *
     * @param int $sceneId Сцена.
     * @param array<int, mixed> $ids Id фигур.
     *
     * @return array<int, GamePieceRecord> Фигуры.
     *
     * @throws GameInvalidException Если строка битая.
     */
    public function findBySceneAndIds(int $sceneId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            $ids,
            static fn (mixed $id): bool => is_int($id) && $id > 0,
        )));
        if ($ids === []) {
            return [];
        }

        $listResult = $this->errors->list(
            $this->pieceRecords,
            ListQuery::fromOptions([
                'filter' => ['=scene_id' => $sceneId, '=id' => $ids],
                'sort' => ['id' => 'asc'],
                'limit' => 10000,
                'offset' => 0,
                'countTotal' => false,
            ]),
            'Game piece query is invalid',
        );
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = GamePieceRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Фигура по id.
     *
     * @param int $pieceId Id.
     *
     * @return GamePieceRecord Фигура.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если строка битая.
     */
    public function getById(int $pieceId): GamePieceRecord
    {
        $row = $this->pieceRecords->getById($pieceId);
        if ($row === null) {
            throw new GameNotFoundException('Game piece was not found');
        }

        return GamePieceRecord::fromNormalized($row);
    }

    /**
     * Добавляет фигуру.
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
            $this->pieceRecords,
            ['scene_id' => $sceneId] + $fields,
            'Game piece row is invalid',
        );
    }

    /**
     * Пишет фигуру, если её версия совпала, и поднимает версию на один.
     *
     * @param int $pieceId Id.
     * @param int $expectedVersion Версия, которую загрузил клиент.
     * @param array<string, mixed> $fields Поля без версии.
     *
     * @return GamePieceRecord Фигура после записи.
     *
     * @throws GameSceneConflictException Если версия устарела.
     * @throws GameInvalidException Если поле недопустимо.
     * @throws GameNotFoundException Если строки нет.
     */
    public function updateVersioned(int $pieceId, int $expectedVersion, array $fields): GamePieceRecord
    {
        try {
            $updated = $this->conditionalPieceRecords->updateConditional(
                $pieceId,
                new ConditionalCas('version', $expectedVersion),
                $fields + ['updated_at' => DateTime::now()],
            );
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('Game piece field is invalid', $exception);
        }

        if ($updated) {
            return $this->getById($pieceId);
        }

        $current = $this->getById($pieceId);

        throw new GameSceneConflictException(
            null,
            null,
            $current->getVersion(),
            'Game piece version conflict',
        );
    }

    /**
     * Пишет геометрию фигуры без CAS: высоту, базу и производный радиус.
     *
     * @param int $pieceId Id.
     * @param array<string, mixed> $fields Поля геометрии.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле недопустимо.
     * @throws GameNotFoundException Если строки нет.
     */
    public function updateGeometry(int $pieceId, array $fields): void
    {
        try {
            $this->pieceRecords->update($pieceId, $fields + ['updated_at' => DateTime::now()]);
        } catch (
            FieldRequiredException
            | FieldInvalidException
            | MapInvalidException
            | RowWriteFailedException $exception
        ) {
            throw new GameInvalidException('Game piece geometry is invalid', $exception);
        } catch (RowNotFoundException $exception) {
            throw new GameNotFoundException('Game piece was not found', $exception);
        }
    }

    /**
     * Удаляет фигуру.
     *
     * @param int $pieceId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если удаление запрещено.
     */
    public function delete(int $pieceId): void
    {
        $this->errors->deleteById($this->pieceRecords, $pieceId, 'Game piece cannot be deleted');
    }
}
