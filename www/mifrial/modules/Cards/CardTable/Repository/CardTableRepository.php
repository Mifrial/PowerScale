<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardTableRecord;
use Mifrial\Cards\CardTable\Enum\TableStatus;
use Mifrial\Core\SmartTable\Dto\ConditionalCas;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IConditionalOpenedRecords;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки `card_table` с условными операциями версии.
 */
final class CardTableRepository
{
    private const CHUNK = 500;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки.
     * @param IConditionalOpenedRecords $conditional Строки CAS.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
        private readonly IConditionalOpenedRecords $conditional,
    ) {
    }

    /**
     * Добавляет стол.
     *
     * @param int $hostId Хост.
     * @param string $ruleset Система.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return int Id.
     */
    public function add(int $hostId, string $ruleset, string $mode, string $name, bool $hotSeat = false): int
    {
        try {
            return $this->recordStore->add([
                'host_id' => $hostId,
                'ruleset' => $ruleset,
                'mode' => $mode,
                'name' => $name,
                'status' => TableStatus::PREPARING->value,
                'version' => 1,
                'round' => 0,
                'phase' => '',
                'hot_seat' => $hotSeat,
            ]);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table field is invalid', $exception);
        }
    }

    /**
     * Стол по id.
     *
     * @param int $id Идентификатор.
     *
     * @return CardTableRecord Запись.
     */
    public function getById(int $id): CardTableRecord
    {
        $row = $this->recordStore->getById($id, null);
        if ($row === null) {
            throw new CardNotFoundException('Card table was not found');
        }

        return CardTableRecord::fromNormalized($row);
    }

    /**
     * Столы по id.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardTableRecord> Записи по id.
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
                $record = CardTableRecord::fromNormalized($row);
                $records[$record->getId()] = $record;
            }
        }

        return $records;
    }

    /**
     * Все столы (для сборки списка без JOIN).
     *
     * @return array<int, CardTableRecord> Записи.
     */
    public function findAll(): array
    {
        $records = [];
        $afterId = 0;
        while (true) {
            $clauses = $afterId > 0 ? [['>id' => $afterId]] : [];
            $options = ['sort' => ['id' => 'asc'], 'limit' => self::CHUNK];
            if ($clauses !== []) {
                $options['filter'] = $clauses[0];
            }

            $rows = $this->readList(ListQuery::fromOptions($options))->rows();
            foreach ($rows as $row) {
                $record = CardTableRecord::fromNormalized($row);
                $records[] = $record;
                $afterId = $record->getId();
            }

            if (count($rows) < self::CHUNK) {
                return $records;
            }
        }
    }

    /**
     * Столы по статусу.
     *
     * @param TableStatus $status Статус.
     *
     * @return array<int, CardTableRecord> Записи.
     */
    public function findByStatus(TableStatus $status): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=status' => $status->value],
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(static fn (array $row): CardTableRecord => CardTableRecord::fromNormalized($row), $rows);
    }

    /**
     * Удаляет стол.
     *
     * @param int $id Идентификатор.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card table was not found', $exception);
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card table delete is invalid', $exception);
        }
    }

    /**
     * Читает строку с блокировкой для CAS.
     *
     * @param int $id Идентификатор.
     *
     * @return CardTableRecord|null Запись или null.
     */
    public function getCurrentConditional(int $id): ?CardTableRecord
    {
        $row = $this->conditional->getCurrentById($id);

        return $row === null ? null : CardTableRecord::fromNormalized($row);
    }

    /**
     * Условно обновляет версию и поля.
     *
     * @param int $id Стол.
     * @param int $expectedVersion Ожидаемая версия.
     * @param array<string, mixed> $values Поля без version.
     *
     * @return bool true при успехе.
     */
    public function updateConditional(int $id, int $expectedVersion, array $values): bool
    {
        try {
            return $this->conditional->updateConditional(
                $id,
                new ConditionalCas('version', $expectedVersion),
                $values,
            );
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table update is invalid', $exception);
        }
    }

    /**
     * Обновляет строку без CAS (служебно/тесты).
     *
     * @param int $id Стол.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $id, array $values): void
    {
        try {
            $this->recordStore->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card table was not found', $exception);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table update is invalid', $exception);
        }
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $query Запрос.
     *
     * @return \Mifrial\Core\SmartTable\Dto\ListResult Результат.
     */
    private function readList(ListQuery $query): ListResult
    {
        try {
            return $this->recordStore->getList($query, null);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card table list is invalid', $exception);
        }
    }
}
