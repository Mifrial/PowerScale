<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardInstanceRecord;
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
 * Строки `card_instance`.
 */
final class CardInstanceRepository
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
     * Добавляет экземпляры пачкой.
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
            throw new CardInvalidException('Card instance field is invalid', $exception);
        }
    }

    /**
     * Экземпляры зон чанками.
     *
     * @param array<int, int> $zoneIds Зоны.
     *
     * @return array<int, CardInstanceRecord> Экземпляры.
     */
    public function findByZoneIds(array $zoneIds): array
    {
        $unique = array_values(array_unique(array_filter($zoneIds, static fn (int $id): bool => $id > 0)));
        $records = [];
        foreach (array_chunk($unique, self::CHUNK) as $chunk) {
            $rows = $this->readList(ListQuery::fromOptions([
                'filter' => ['=zone_id' => $chunk],
                'sort' => ['position' => 'asc', 'id' => 'asc'],
                'limit' => 10000,
            ]))->rows();
            foreach ($rows as $row) {
                $records[] = CardInstanceRecord::fromNormalized($row);
            }
        }

        return $records;
    }

    /**
     * Экземпляры по списку id чанками ≤500.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardInstanceRecord> Записи по id.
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
                $record = CardInstanceRecord::fromNormalized($row);
                $records[$record->getId()] = $record;
            }
        }

        return $records;
    }

    /**
     * Экземпляр по id.
     *
     * @param int $id Id.
     *
     * @return CardInstanceRecord Запись.
     */
    public function getById(int $id): CardInstanceRecord
    {
        $row = $this->recordStore->getById($id, null);
        if ($row === null) {
            throw new CardNotFoundException('Card instance was not found');
        }

        return CardInstanceRecord::fromNormalized($row);
    }

    /**
     * Меняет поля экземпляра.
     *
     * @param int $id Id.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $id, array $values): void
    {
        try {
            $this->recordStore->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card instance was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card instance update is invalid', $exception);
        }
    }

    /**
     * Удаляет экземпляр по id.
     *
     * @param int $id Id.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card instance was not found', $exception);
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card instance delete is invalid', $exception);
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
            throw new CardInvalidException('Card instance list is invalid', $exception);
        }
    }
}
