<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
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
 * Строки `card_deck_entry`.
 */
final class CardDeckEntryRepository
{
    private const CURSOR_PAGE = 500;

    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки `card_deck_entry`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Добавляет запись состава.
     *
     * @param int $deckId Колода.
     * @param int $definitionId Определение.
     * @param int $count Количество.
     * @param string|null $sectionCode Секция состава.
     *
     * @return int Id.
     *
     * @throws CardInvalidException Если запись не удалась.
     */
    public function add(int $deckId, int $definitionId, int $count, ?string $sectionCode = null): int
    {
        try {
            return $this->recordStore->add([
                'deck_id' => $deckId,
                'definition_id' => $definitionId,
                'count' => $count,
                'section_code' => $sectionCode,
            ]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card deck entry field is invalid', $exception);
        }
    }

    /**
     * Меняет количество копий записи.
     *
     * @param int $id Идентификатор записи.
     * @param int $count Количество.
     * @param string|null $sectionCode Секция состава.
     *
     * @return void
     *
     * @throws CardInvalidException Если запись не удалась.
     */
    public function updateEntry(int $id, int $count, ?string $sectionCode = null): void
    {
        try {
            $this->recordStore->update($id, ['count' => $count, 'section_code' => $sectionCode]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | RowNotFoundException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card deck entry field is invalid', $exception);
        }
    }

    /**
     * Меняет количество копий записи.
     *
     * @param int $id Идентификатор записи.
     * @param int $count Количество.
     *
     * @return void
     */
    public function updateCount(int $id, int $count): void
    {
        $this->updateEntry($id, $count, null);
    }

    /**
     * Удаляет запись состава.
     *
     * @param int $id Идентификатор записи.
     *
     * @return void
     *
     * @throws CardInvalidException Если удаление не удалось.
     */
    public function deleteById(int $id): void
    {
        try {
            $this->recordStore->delete($id);
        } catch (
            ReferenceConstraintException
            | RowNotFoundException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card deck entry delete is invalid', $exception);
        }
    }

    /**
     * Курсорная страница состава после id.
     *
     * @param int $deckId Колода.
     * @param int $afterId Последний виденный id.
     * @param int $limit Размер страницы.
     *
     * @return array<int, CardDeckEntryRecord> Записи.
     *
     * @throws CardInvalidException Если лимит неверен или чтение не удалось.
     */
    public function findByDeckIdAfter(int $deckId, int $afterId, int $limit): array
    {
        if ($limit < 1 || $limit > ListQuery::MAX_LIMIT) {
            throw new CardInvalidException('Card deck entry cursor limit is invalid');
        }

        $clauses = [['=deck_id' => $deckId]];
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
            $records[] = CardDeckEntryRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Читает весь состав колоды курсорными страницами.
     *
     * @param int $deckId Колода.
     *
     * @return array<int, CardDeckEntryRecord> Записи по id ASC.
     */
    public function findByDeckId(int $deckId): array
    {
        $records = [];
        $afterId = 0;
        while (true) {
            $page = $this->findByDeckIdAfter($deckId, $afterId, self::CURSOR_PAGE);
            foreach ($page as $record) {
                $records[] = $record;
                $afterId = $record->getId();
            }

            if (count($page) < self::CURSOR_PAGE) {
                return $records;
            }
        }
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
            throw new CardInvalidException('Card deck entry list is invalid', $exception);
        }
    }
}
