<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardTable\Dto\CardLinkNew;
use Mifrial\Cards\CardTable\Dto\CardLinkRecord;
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
 * Строки `card_link`.
 */
final class CardLinkRepository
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
     * Связи стола.
     *
     * @param int $tableId Стол.
     *
     * @return array<int, CardLinkRecord> Связи.
     */
    public function findByTableId(int $tableId): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'filter' => ['=table_id' => $tableId],
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(static fn (array $row): CardLinkRecord => CardLinkRecord::fromNormalized($row), $rows);
    }

    /**
     * Связь по id.
     *
     * @param int $id Id.
     *
     * @return CardLinkRecord Запись.
     */
    public function getById(int $id): CardLinkRecord
    {
        $row = $this->recordStore->getById($id, null);
        if ($row === null) {
            throw new CardNotFoundException('Card link was not found');
        }

        return CardLinkRecord::fromNormalized($row);
    }

    /**
     * Добавляет связь.
     *
     * @param CardLinkNew $new Поля.
     *
     * @return int Id.
     */
    public function add(CardLinkNew $new): int
    {
        try {
            return $this->recordStore->add($new->fields());
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card link field is invalid', $exception);
        }
    }

    /**
     * Удаляет связь.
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
            throw new CardNotFoundException('Card link was not found', $exception);
        } catch (ReferenceConstraintException | RowWriteFailedException $exception) {
            throw new CardInvalidException('Card link delete is invalid', $exception);
        }
    }

    /**
     * Удаляет связи экземпляров.
     *
     * @param array<int, int> $instanceIds Экземпляры.
     *
     * @return void
     */
    public function deleteByInstanceIds(array $instanceIds): void
    {
        if ($instanceIds === []) {
            return;
        }

        $wanted = array_fill_keys($instanceIds, true);
        $links = $this->findAllLinks();
        foreach ($links as $link) {
            if (
                !isset($wanted[$link->getParentInstanceId()])
                && !isset($wanted[$link->getChildInstanceId()])
            ) {
                continue;
            }

            $this->delete($link->getId());
        }
    }

    /**
     * Читает связи всех столов для явной чистки по экземплярам.
     *
     * @return array<int, CardLinkRecord> Связи.
     */
    private function findAllLinks(): array
    {
        $rows = $this->readList(ListQuery::fromOptions([
            'sort' => ['id' => 'asc'],
            'limit' => 10000,
        ]))->rows();

        return array_map(static fn (array $row): CardLinkRecord => CardLinkRecord::fromNormalized($row), $rows);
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
            throw new CardInvalidException('Card link list is invalid', $exception);
        }
    }
}
