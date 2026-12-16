<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Repository;

use Mifrial\Cards\Card\Enum\CardForm;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Dto\CardDefinitionQuery;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardImageDisplay;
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
 * Строки `card_definition`.
 */
class CardDefinitionRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки `card_definition`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Добавляет определение карты.
     *
     * @param int $setId Набор.
     * @param CardForm $form Форма карты.
     * @param array<int, string> $types Типы.
     * @param string $name Название.
     * @param array<string, mixed> $fields Поля.
     * @param int|null $imageId Файл картинки.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     * @param array<int, array{definitionId: int, count: int}> $startingCards Стартовые карты.
     * @param array<int, array{type: string, count: int}> $startingCounters Стартовые жетоны.
     * @param array<int, int> $requiredCards Требуемые карты.
     * @param bool $deckable Доступна в конструкторе колоды.
     *
     * @return int Id.
     */
    public function add(
        int $setId,
        CardForm $form,
        array $types,
        string $name,
        array $fields,
        ?int $imageId,
        CardImageDisplay $imageDisplay,
        array $startingCards = [],
        array $startingCounters = [],
        array $requiredCards = [],
        bool $deckable = true,
    ): int {
        try {
            return $this->recordStore->add([
                'set_id' => $setId,
                'form' => $form->value,
                'types' => $types,
                'name' => $name,
                'fields' => $fields,
                'image_id' => $imageId,
                'image_display' => $imageDisplay->toArray(),
                'starting_cards' => $startingCards,
                'starting_counters' => $startingCounters,
                'required_cards' => $requiredCards,
                'deckable' => $deckable,
            ]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card definition field is invalid', $exception);
        }
    }

    /**
     * Возвращает определение по id, включая выключенное.
     *
     * @param int $id Идентификатор.
     *
     * @return CardDefinitionRecord Запись.
     */
    public function getById(int $id): CardDefinitionRecord
    {
        $row = $this->recordStore->getById($id);
        if ($row === null) {
            throw new CardNotFoundException('Card definition was not found');
        }

        return CardDefinitionRecord::fromNormalized($row);
    }

    /**
     * Возвращает определения по списку id, включая выключенные.
     *
     * @param array<int, int> $ids Идентификаторы.
     *
     * @return array<int, CardDefinitionRecord> Записи по id.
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
                $record = CardDefinitionRecord::fromNormalized($row);
                $records[$record->getId()] = $record;
            }
        }

        return $records;
    }

    /**
     * Страница активных определений активных наборов.
     *
     * @param CardDefinitionQuery $query Фильтр.
     * @param array<int, int> $activeSetIds Активные наборы для фильтра.
     *
     * @return array<int, CardDefinitionRecord> Записи.
     */
    public function findPage(CardDefinitionQuery $query, array $activeSetIds): array
    {
        $filter = $this->pageFilter($query, $activeSetIds);
        if ($filter === null) {
            return [];
        }

        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $filter,
            'sort' => ['id' => 'asc'],
            'limit' => $query->limit,
            'offset' => $query->offset,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardDefinitionRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Количество активных определений по фильтру.
     *
     * @param CardDefinitionQuery $query Фильтр.
     * @param array<int, int> $activeSetIds Активные наборы для фильтра.
     *
     * @return int Всего.
     */
    public function countPage(CardDefinitionQuery $query, array $activeSetIds): int
    {
        $filter = $this->pageFilter($query, $activeSetIds);
        if ($filter === null) {
            return 0;
        }

        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $filter,
            'sort' => ['id' => 'asc'],
            'limit' => 1,
            'offset' => 0,
            'countTotal' => true,
        ]));

        return $listResult->total() ?? 0;
    }

    /**
     * Количество активных определений набора.
     *
     * @param int $setId Набор.
     *
     * @return int Всего.
     */
    public function countBySet(int $setId): int
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => ['LOGIC' => 'AND', ['=active' => true], ['=set_id' => $setId]],
            'sort' => ['id' => 'asc'],
            'limit' => 1,
            'offset' => 0,
            'countTotal' => true,
        ]));

        return $listResult->total() ?? 0;
    }

    /**
     * Меняет определение целиком.
     *
     * @param int $id Идентификатор.
     * @param CardForm $form Форма.
     * @param array<int, string> $types Типы.
     * @param string $name Название.
     * @param array<string, mixed> $fields Поля.
     * @param int|null $imageId Файл.
     * @param CardImageDisplay $imageDisplay Параметры показа картинки.
     * @param array<int, array{definitionId: int, count: int}> $startingCards Стартовые карты.
     * @param array<int, array{type: string, count: int}> $startingCounters Стартовые жетоны.
     * @param array<int, int> $requiredCards Требуемые карты.
     * @param bool $deckable Доступна в конструкторе колоды.
     *
     * @return void
     */
    public function update(
        int $id,
        CardForm $form,
        array $types,
        string $name,
        array $fields,
        ?int $imageId,
        CardImageDisplay $imageDisplay,
        array $startingCards = [],
        array $startingCounters = [],
        array $requiredCards = [],
        bool $deckable = true,
    ): void {
        $this->write($id, [
            'form' => $form->value,
            'types' => $types,
            'name' => $name,
            'fields' => $fields,
            'image_id' => $imageId,
            'image_display' => $imageDisplay->toArray(),
            'starting_cards' => $startingCards,
            'starting_counters' => $startingCounters,
            'required_cards' => $requiredCards,
            'deckable' => $deckable,
            'updated_at' => DateTime::now(),
        ]);
    }

    /**
     * Меняет флаг активности определения.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return void
     */
    public function setActive(int $id, bool $active): void
    {
        $this->write($id, ['active' => $active, 'updated_at' => DateTime::now()]);
    }

    /**
     * Активные определения по набору одним запросом.
     *
     * @param array<int, int> $setIds Наборы.
     *
     * @return array<int, CardDefinitionRecord> Записи.
     */
    public function findActiveBySetIds(array $setIds): array
    {
        if ($setIds === []) {
            return [];
        }

        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => ['LOGIC' => 'AND', ['=active' => true], ['=set_id' => array_values($setIds)]],
            'sort' => ['id' => 'asc'],
            'limit' => ListQuery::MAX_LIMIT,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardDefinitionRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Курсорная страница активных определений набора.
     *
     * @param int $setId Набор.
     * @param int $afterDefinitionId Последний виденный id.
     * @param int $limit Размер страницы.
     *
     * @return array<int, CardDefinitionRecord> Записи.
     */
    public function findActiveBySetAfter(int $setId, int $afterDefinitionId, int $limit): array
    {
        if ($limit < 1 || $limit > ListQuery::MAX_LIMIT) {
            throw new CardInvalidException('Card definition cursor limit is invalid');
        }

        $conditions = [['=active' => true], ['=set_id' => $setId]];
        if ($afterDefinitionId > 0) {
            $conditions[] = ['>id' => $afterDefinitionId];
        }

        $group = ['LOGIC' => 'AND'];
        foreach ($conditions as $condition) {
            $group[] = $condition;
        }

        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $group,
            'sort' => ['id' => 'asc'],
            'limit' => $limit,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardDefinitionRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Фильтр страницы определений.
     *
     * @param CardDefinitionQuery $query Фильтр.
     * @param array<int, int> $activeSetIds Активные наборы.
     *
     * @return array<string|int, mixed>|null Дерево или null для пустого результата.
     */
    private function pageFilter(CardDefinitionQuery $query, array $activeSetIds): ?array
    {
        $clauses = [['=active' => true]];
        if ($query->setId !== null) {
            $clauses[] = ['=set_id' => $query->setId];
        } elseif ($activeSetIds === []) {
            return null;
        } else {
            $clauses[] = ['=set_id' => array_values($activeSetIds)];
        }

        if ($query->form !== null) {
            $clauses[] = ['=form' => $query->form];
        }

        $searchQuery = trim($query->q ?? '');
        if ($searchQuery !== '') {
            $clauses[] = ['%name' => '%' . addcslashes($searchQuery, '%_\\') . '%'];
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
            throw new CardNotFoundException('Card definition was not found', $exception);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card definition field is invalid', $exception);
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
            throw new CardInvalidException('Card definition list is invalid', $exception);
        }
    }
}
