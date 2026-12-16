<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardDeck\Dto\CardDeckQuery;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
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
 * Строки `card_deck`.
 */
final class CardDeckRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки `card_deck`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Добавляет колоду.
     *
     * @param int $ownerId Владелец.
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     *
     * @return int Id.
     *
     * @throws CardInvalidException Если запись не удалась.
     */
    public function add(int $ownerId, string $ruleset, string $mode, string $name): int
    {
        try {
            return $this->recordStore->add([
                'owner_id' => $ownerId,
                'ruleset' => $ruleset,
                'mode' => $mode,
                'name' => $name,
                'active' => true,
            ]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card deck field is invalid', $exception);
        }
    }

    /**
     * Возвращает колоду по id, включая выключенную.
     *
     * @param int $id Идентификатор.
     *
     * @return CardDeckRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если строка битая.
     */
    public function getById(int $id): CardDeckRecord
    {
        $row = $this->recordStore->getById($id);
        if ($row === null) {
            throw new CardNotFoundException('Card deck was not found');
        }

        return CardDeckRecord::fromNormalized($row);
    }

    /**
     * Страница активных колод.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return array<int, CardDeckRecord> Записи.
     */
    public function findPage(CardDeckQuery $query): array
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $this->pageFilter($query),
            'sort' => ['id' => 'asc'],
            'limit' => $query->limit,
            'offset' => $query->offset,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardDeckRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Количество активных колод по фильтру.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function count(CardDeckQuery $query): int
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
     * Меняет название колоды.
     *
     * @param int $id Колода.
     * @param string $name Новое название.
     *
     * @return void
     */
    public function updateName(int $id, string $name): void
    {
        $this->write($id, ['name' => $name, 'updated_at' => DateTime::now()]);
    }

    /**
     * Меняет флаг активности колоды.
     *
     * @param int $id Колода.
     * @param bool $active Флаг.
     *
     * @return void
     */
    public function setActive(int $id, bool $active): void
    {
        $this->write($id, ['active' => $active, 'updated_at' => DateTime::now()]);
    }

    /**
     * Фильтр страницы активных колод.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return array<string|int, mixed> Дерево WHERE.
     */
    private function pageFilter(CardDeckQuery $query): array
    {
        $clauses = [['=active' => true]];
        if ($query->ruleset !== null && trim($query->ruleset) !== '') {
            $clauses[] = ['=ruleset' => trim($query->ruleset)];
        }

        if ($query->mode !== null && trim($query->mode) !== '') {
            $clauses[] = ['=mode' => trim($query->mode)];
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
            throw new CardNotFoundException('Card deck was not found', $exception);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card deck field is invalid', $exception);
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
            throw new CardInvalidException('Card deck list is invalid', $exception);
        }
    }
}
