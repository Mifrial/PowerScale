<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;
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
 * Строки `card_guide_section`.
 */
final class CardGuideSectionRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки `card_guide_section`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
    ) {
    }

    /**
     * Возвращает раздел по id, включая выключенный.
     *
     * @param int $id Идентификатор.
     *
     * @return CardGuideSectionRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если строка битая.
     */
    public function getById(int $id): CardGuideSectionRecord
    {
        $row = $this->recordStore->getById($id);
        if ($row === null) {
            throw new CardNotFoundException('Card guide section was not found');
        }

        return CardGuideSectionRecord::fromNormalized($row);
    }

    /**
     * Возвращает разделы системы в порядке position, id.
     *
     * @param string $ruleset Код системы правил.
     * @param bool $includeInactive Включать выключенные разделы.
     *
     * @return array<int, CardGuideSectionRecord> Записи.
     *
     * @throws CardInvalidException Если выборка или строки битые.
     */
    public function findByRuleset(string $ruleset, bool $includeInactive): array
    {
        $clauses = [['=ruleset' => $ruleset]];
        if (!$includeInactive) {
            $clauses[] = ['=active' => true];
        }

        $filter = count($clauses) === 1
            ? $clauses[0]
            : ['LOGIC' => 'AND', $clauses[0], $clauses[1]];
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => $filter,
            'sort' => ['position' => 'asc', 'id' => 'asc'],
            'limit' => ListQuery::MAX_LIMIT,
            'offset' => 0,
        ]));
        $records = [];
        foreach ($listResult->rows() as $row) {
            $records[] = CardGuideSectionRecord::fromNormalized($row);
        }

        return $records;
    }

    /**
     * Проверяет наличие любого раздела системы, включая выключенные.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return bool true, если есть хоть один раздел.
     *
     * @throws CardInvalidException Если выборка битая.
     */
    public function hasAnyForRuleset(string $ruleset): bool
    {
        $listResult = $this->readList(ListQuery::fromOptions([
            'filter' => ['=ruleset' => $ruleset],
            'sort' => ['id' => 'asc'],
            'limit' => 1,
            'offset' => 0,
        ]));

        return $listResult->rows() !== [];
    }

    /**
     * Добавляет раздел.
     *
     * @param CardGuideSectionNew $new Поля раздела.
     * @param int $position Позиция.
     * @param bool $active Активность.
     *
     * @return int Id.
     *
     * @throws CardInvalidException Если запись не удалась.
     */
    public function add(CardGuideSectionNew $new, int $position, bool $active = true): int
    {
        try {
            return $this->recordStore->add([
                'ruleset' => $new->getRuleset(),
                'position' => $position,
                'title' => $new->getTitle(),
                'html' => $new->getHtml(),
                'active' => $active,
            ]);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card guide section field is invalid', $exception);
        }
    }

    /**
     * Меняет заголовок и HTML раздела.
     *
     * @param int $id Идентификатор.
     * @param string $title Заголовок.
     * @param string $html HTML.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function updateTitleHtml(int $id, string $title, string $html): void
    {
        $this->write($id, ['title' => $title, 'html' => $html, 'updated_at' => DateTime::now()]);
    }

    /**
     * Меняет флаг активности раздела.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function setActive(int $id, bool $active): void
    {
        $this->write($id, ['active' => $active, 'updated_at' => DateTime::now()]);
    }

    /**
     * Меняет позицию раздела.
     *
     * @param int $id Идентификатор.
     * @param int $position Позиция.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function setPosition(int $id, int $position): void
    {
        $this->write($id, ['position' => $position, 'updated_at' => DateTime::now()]);
    }

    /**
     * Пишет поля строки с маппингом ошибок.
     *
     * @param int $id Идентификатор.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    private function write(int $id, array $values): void
    {
        try {
            $this->recordStore->update($id, $values);
        } catch (RowNotFoundException $exception) {
            throw new CardNotFoundException('Card guide section was not found', $exception);
        } catch (
            FieldInvalidException
            | MapInvalidException
            | ReferenceConstraintException
            | UniqueConstraintException
            | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card guide section field is invalid', $exception);
        }
    }

    /**
     * Читает список с маппингом ошибок.
     *
     * @param ListQuery $listQuery Запрос.
     *
     * @return ListResult Результат.
     *
     * @throws CardInvalidException Если выборка битая.
     */
    private function readList(ListQuery $listQuery): ListResult
    {
        try {
            return $this->recordStore->getList($listQuery);
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card guide section list is invalid', $exception);
        }
    }
}
