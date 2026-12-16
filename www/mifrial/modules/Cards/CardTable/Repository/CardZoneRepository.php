<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardZoneRecord;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_zone`.
 */
final class CardZoneRepository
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
     * Добавляет зоны пачкой.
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
            throw new CardInvalidException('Card zone field is invalid', $exception);
        }
    }

    /**
     * Зоны стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, CardZoneRecord> Зоны.
     */
    public function findByTableId(int $tableId): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(static fn (array $row): CardZoneRecord => CardZoneRecord::fromNormalized($row), $rows);
    }

    /**
     * Зоны по списку id чанками ≤500.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardZoneRecord> Записи по id.
     */
    public function findByIds(array $ids): array
    {
        $unique = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        $records = [];
        foreach (array_chunk($unique, self::CHUNK) as $chunk) {
            $rows = $this->readList(ListQuery::fromOptions([
                'filter' => ['=id' => $chunk],
                'sort' => ['id' => 'asc'],
                'limit' => count($chunk),
            ]))->rows();
            foreach ($rows as $row) {
                $record = CardZoneRecord::fromNormalized($row);
                $records[$record->getId()] = $record;
            }
        }

        return $records;
    }

    /**
     * Зона по id.
     *
     * @param int $id Id.
     *
     * @return CardZoneRecord Запись.
     */
    public function getById(int $id): CardZoneRecord
    {
        $row = $this->recordStore->getById($id, null);
        if ($row === null) {
            throw new CardNotFoundException('Card zone was not found');
        }

        return CardZoneRecord::fromNormalized($row);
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
            throw new CardInvalidException('Card zone list is invalid', $exception);
        }
    }
}
