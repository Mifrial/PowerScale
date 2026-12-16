<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardCounterNew;
use Mifrial\Cards\CardTable\Dto\CardCounterPatch;
use Mifrial\Cards\CardTable\Dto\CardCounterRecord;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;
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
 * Строки `card_counter`.
 */
final class CardCounterRepository
{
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
     * Счётчики стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, CardCounterRecord> Счётчики.
     */
    public function findByTableId(int $tableId): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['type' => 'asc', 'id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(static fn (array $row): CardCounterRecord => CardCounterRecord::fromNormalized($row), $rows);
    }

    /**
     * Счётчик цели и типа.
     *
     * @param int $tableId Стол.
     * @param CounterTargetType $targetType Вид цели.
     * @param int $targetId Id цели.
     * @param string $type Тип счётчика.
     *
     * @return CardCounterRecord|null Счётчик.
     */
    public function getByTargetAndType(
        int $tableId,
        CounterTargetType $targetType,
        int $targetId,
        string $type,
    ): ?CardCounterRecord {
        foreach ($this->findByTableId($tableId) as $record) {
            if (
                $record->getTargetType() === $targetType
                && $record->getTargetId() === $targetId
                && $record->getType() === $type
            ) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Счётчики цели.
     *
     * @param int $tableId Стол.
     * @param CounterTargetType $targetType Вид цели.
     * @param int $targetId Id цели.
     *
     * @return array<int, CardCounterRecord> Счётчики.
     */
    public function findByTarget(int $tableId, CounterTargetType $targetType, int $targetId): array
    {
        return array_values(array_filter(
            $this->findByTableId($tableId),
            static fn (CardCounterRecord $record): bool => $record->getTargetType() === $targetType
                && $record->getTargetId() === $targetId,
        ));
    }

    /**
     * Добавляет счётчик.
     *
     * @param CardCounterNew $new Поля.
     *
     * @return int Id.
     */
    public function add(CardCounterNew $new): int
    {
        try {
            return $this->recordStore->add($new->fields());
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card counter field is invalid', $exception);
        }
    }

    /**
     * Обновляет счётчик.
     *
     * @param int $id Id.
     * @param CardCounterPatch $patch Поля.
     *
     * @return void
     */
    public function update(int $id, CardCounterPatch $patch): void
    {
        try {
            $this->recordStore->update($id, $patch->fields());
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card counter was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card counter update is invalid', $exception);
        }
    }

    /**
     * Удаляет счётчик по id.
     *
     * @param int $id Id.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        $this->deleteById($id);
    }

    /**
     * Удаляет счётчик по id.
     *
     * @param int $id Id.
     *
     * @return void
     */
    public function deleteById(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException) {
            return;
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card counter delete is invalid', $exception);
        }
    }

    /**
     * Удаляет счётчики целей одного вида.
     *
     * @param int $tableId Стол.
     * @param CounterTargetType $targetType Вид цели.
     * @param array<int, int> $targetIds Id целей.
     *
     * @return void
     */
    public function deleteByTarget(int $tableId, CounterTargetType $targetType, array $targetIds): void
    {
        if ($targetIds === []) {
            return;
        }

        $wanted = array_fill_keys($targetIds, true);
        foreach ($this->findByTableId($tableId) as $record) {
            if ($record->getTargetType() !== $targetType || !isset($wanted[$record->getTargetId()])) {
                continue;
            }

            $this->deleteById($record->getId());
        }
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
            throw new CardInvalidException('Card counter list is invalid', $exception);
        }
    }
}
