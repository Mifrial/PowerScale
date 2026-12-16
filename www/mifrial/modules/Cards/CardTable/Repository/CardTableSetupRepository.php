<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Dto\TableSetupChoiceRecord;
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
 * Строки `card_table_setup`.
 */
final class CardTableSetupRepository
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
     * Все стартовые выборы стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, TableSetupChoiceRecord> Записи.
     */
    public function findByTableId(int $tableId): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(
            static fn (array $row): TableSetupChoiceRecord => TableSetupChoiceRecord::fromNormalized($row),
            $rows,
        );
    }

    /**
     * Удаляет все выборы стола.
     *
     * @param int $tableId Стол.
     *
     * @return void
     */
    public function deleteByTableId(int $tableId): void
    {
        foreach ($this->findByTableId($tableId) as $record) {
            $this->deleteById($record->getId());
        }
    }

    /**
     * Удаляет выборы области (scope_key) стола.
     *
     * @param int $tableId Стол.
     * @param string $scopeKey Ключ области.
     *
     * @return void
     */
    public function deleteByScope(int $tableId, string $scopeKey): void
    {
        foreach ($this->findByTableId($tableId) as $record) {
            if ($record->getScopeKey() === $scopeKey) {
                $this->deleteById($record->getId());
            }
        }
    }

    /**
     * Вставляет выборы.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return void
     */
    public function addMany(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        try {
            $this->recordStore->addMany($rows);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table setup field is invalid', $exception);
        }
    }

    /**
     * Удаляет строку.
     *
     * @param int $id Id.
     *
     * @return void
     */
    private function deleteById(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (RowNotFoundException | ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card table setup delete is invalid', $exception);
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
            throw new CardInvalidException('Card table setup list is invalid', $exception);
        }
    }
}
