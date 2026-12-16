<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableSeatRecord;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_table_seat`.
 */
final class CardTableSeatRepository
{
    private const CHUNK = 500;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Добавляет стул.
     *
     * @param int $tableId Стол.
     * @param int $position Позиция.
     * @param int|null $userId Занявший.
     * @param int|null $reservedUserId Резерв.
     *
     * @return int Id.
     */
    public function add(int $tableId, int $position, ?int $userId, ?int $reservedUserId): int
    {
        try {
            return $this->recordStore->add([
                'table_id' => $tableId,
                'position' => $position,
                'user_id' => $userId,
                'reserved_user_id' => $reservedUserId,
                'deck_id' => null,
            ]);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table seat field is invalid', $exception, ['field' => 'seats']);
        }
    }

    /**
     * Добавляет стулья пачкой.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Id в порядке входа.
     */
    public function addMany(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        try {
            return $this->recordStore->addMany($rows);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table seat field is invalid', $exception, ['field' => 'seats']);
        }
    }

    /**
     * Стулья стола по позиции.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, CardTableSeatRecord> Стулья.
     */
    public function findByTableId(int $tableId): array
    {
        return $this->recordsToSeats($this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['position' => 'asc', 'id' => 'asc'],
            'limit' => 100,
        ]))->rows());
    }

    /**
     * Стулья набора столов чанками.
     *
     * @param array<int, int> $tableIds Столы.
     *
     * @return array<int, array<int, CardTableSeatRecord>> Стулья по tableId.
     */
    public function findByTableIds(array $tableIds): array
    {
        $unique = array_values(array_unique(array_filter($tableIds, static fn (int $id): bool => $id > 0)));
        $grouped = [];
        foreach (array_chunk($unique, self::CHUNK) as $chunk) {
            $rows = $this->readList(ListQuery::fromOptions([
                'filter' => ['=table_id' => $chunk],
                'sort' => ['table_id' => 'asc', 'position' => 'asc'],
                'limit' => self::CHUNK * 10,
            ]))->rows();
            foreach ($this->recordsToSeats($rows) as $seat) {
                $grouped[$seat->getTableId()][] = $seat;
            }
        }

        return $grouped;
    }

    /**
     * Стул по id.
     *
     * @param int $id Стул.
     *
     * @return CardTableSeatRecord Запись.
     */
    public function getById(int $id): CardTableSeatRecord
    {
        $row = $this->recordStore->getById($id, null);
        if ($row === null) {
            throw new CardNotFoundException('Card table seat was not found');
        }

        return CardTableSeatRecord::fromNormalized($row);
    }

    /**
     * Меняет поля стула.
     *
     * @param int $id Стул.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $id, array $values): void
    {
        try {
            $this->recordStore->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card table seat was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table seat update is invalid', $exception, ['field' => 'seats']);
        }
    }

    /**
     * Удаляет стул.
     *
     * @param int $id Стул.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card table seat was not found', $exception);
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card table seat delete is invalid', $exception);
        }
    }

    /**
     * Преобразует строки в записи.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, CardTableSeatRecord> Записи.
     */
    private function recordsToSeats(array $rows): array
    {
        return array_map(
            static fn (array $row): CardTableSeatRecord => CardTableSeatRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $query Запрос.
     *
     * @return ListResult Результат.
     */
    private function readList(ListQuery $query): ListResult
    {
        try {
            return $this->recordStore->getList($query, null);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card table seat list is invalid', $exception);
        }
    }
}
