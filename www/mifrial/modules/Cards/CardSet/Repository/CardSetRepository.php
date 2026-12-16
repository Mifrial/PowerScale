<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Dto\CardSetQuery;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Core\Kernel\Value\DateTime;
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
 * Строки `card_set`.
 */
class CardSetRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки `card_set`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Добавляет набор.
     *
     * @param int $ownerId Владелец.
     * @param string $ruleset Система правил.
     * @param string $name Название.
     *
     * @return int Id.
     *
     * @throws CardInvalidException Если запись не удалась.
     */
    public function add(int $ownerId, string $ruleset, string $name): int
    {
        try {
            return $this->recordStore->add([
                'owner_id' => $ownerId,
                'ruleset' => $ruleset,
                'name' => $name,
            ]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card set field is invalid', $exception);
        }
    }

    /**
     * Возвращает набор по id, включая выключенный.
     *
     * @param int $id Идентификатор.
     *
     * @return CardSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если строка битая.
     */
    public function getById(int $id): CardSetRecord
    {
        $row = $this->recordStore->getById($id);
        if ($row === null) {
            throw new CardNotFoundException('Card set was not found');
        }

        return CardSetRecord::fromNormalized($row);
    }

    /**
     * Возвращает наборы по списку id, включая выключенные.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardSetRecord> Записи по id.
     */
    public function findByIds(array $ids): array
    {
        $unique = [];
        foreach ($ids as $id) {
            if ($id > 0) {
                $unique[$id] = $id;
            }
        }

        $records = [];
        foreach (array_chunk(array_values($unique), 500) as $chunk) {
            $listResult = $this->readList(ListQuery::fromOptions([
                'filter' => ['=id' => $chunk],
                'sort' => ['id' => 'asc'],
                'limit' => count($chunk),
            ]));
            foreach ($listResult->rows() as $row) {
                $record = CardSetRecord::fromNormalized($row);
                $records[$record->getId()] = $record;
            }
        }

        return $records;
    }

    /**
     * Страница активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return array<int, CardSetRecord> Записи.
     */
    public function findPage(CardSetQuery $query): array
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $this->pageFilter($query),
            'sort' => ['id' => 'asc'],
            'limit' => $query->limit,
            'offset' => $query->offset,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardSetRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Количество активных наборов по фильтру.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function count(CardSetQuery $query): int
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $this->pageFilter($query),
            'sort' => ['id' => 'asc'],
            'limit' => 1,
            'offset' => 0,
            'countTotal' => true,
        ]));

        return $listResult->total() ?? 0;
    }

    /**
     * Меняет название набора.
     *
     * @param int $id Набор.
     * @param string $name Новое название.
     *
     * @return void
     */
    public function update(int $id, string $name): void
    {
        $this->write($id, ['name' => $name, 'updated_at' => DateTime::now()]);
    }

    /**
     * Меняет флаг активности набора.
     *
     * @param int $id Набор.
     * @param bool $active Флаг.
     *
     * @return void
     */
    public function setActive(int $id, bool $active): void
    {
        $this->write($id, ['active' => $active, 'updated_at' => DateTime::now()]);
    }

    /**
     * Id активных наборов системы правил.
     *
     * @param string $ruleset Код системы.
     *
     * @return array<int, int> Id.
     */
    public function findActiveIdsByRuleset(string $ruleset): array
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => ['LOGIC' => 'AND', ['=active' => true], ['=ruleset' => $ruleset]],
            'sort' => ['id' => 'asc'],
            'limit' => ListQuery::MAX_LIMIT,
        ]));
        $ids = [];
        foreach ($listResult->rows() as $row) {
            if (is_int($row['id'] ?? null)) {
                $ids[] = $row['id'];
            }
        }

        return $ids;
    }

    /**
     * Курсорная страница активных наборов после id.
     *
     * @param int $afterId Последний виденный id.
     * @param int $limit Размер страницы.
     *
     * @return array<int, CardSetRecord> Записи.
     */
    public function findActiveAfter(int $afterId, int $limit): array
    {
        if ($limit < 1 || $limit > ListQuery::MAX_LIMIT) {
            throw new CardInvalidException('Card set cursor limit is invalid');
        }

        $clauses = [['=active' => true]];
        if ($afterId > 0) {
            $clauses[] = ['>id' => $afterId];
        }

        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $this->andGroup($clauses),
            'sort' => ['id' => 'asc'],
            'limit' => $limit,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardSetRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Фильтр страницы активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return array<string|int, mixed> Дерево WHERE.
     */
    private function pageFilter(CardSetQuery $query): array
    {
        $clauses = [['=active' => true]];
        if ($query->ruleset !== null && trim($query->ruleset) !== '') {
            $clauses[] = ['=ruleset' => trim($query->ruleset)];
        }

        if ($query->ownerId !== null) {
            $clauses[] = ['=owner_id' => $query->ownerId];
        }

        $searchQuery = trim($query->q ?? '');
        if ($searchQuery !== '') {
            $clauses[] = ['%name' => '%' . addcslashes($searchQuery, '%_\\') . '%'];
        }

        return $this->andGroup($clauses);
    }

    /**
     * Склеивает условия через AND.
     *
     * @param array<int, array<string, mixed>> $clauses Условия.
     *
     * @return array<string|int, mixed> Дерево.
     */
    private function andGroup(array $clauses): array
    {
        if (count($clauses) === 1) {
            return $clauses[0];
        }

        $group = ['LOGIC' => 'AND'];
        foreach ($clauses as $clause) {
            $group[] = $clause;
        }

        return $group;
    }

    /**
     * Пишет поля строки с маппингом ошибок.
     *
     * @param int $id Идентификатор.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    private function write(int $id, array $values): void
    {
        try {
            $this->recordStore->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card set was not found', $exception);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card set field is invalid', $exception);
        }
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $listQuery Запрос.
     *
     * @return ListResult Результат.
     */
    private function readList(ListQuery $listQuery): ListResult
    {
        try {
            return $this->recordStore->getList($listQuery);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card set list is invalid', $exception);
        }
    }
}
