<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Repository;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Dto\CardTableDeliveryRecord;
use Mifrial\Cards\CardTable\Service\CardTableDeliveryKeys;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Exception\Field\FieldInvalidException;
use Mifrial\Core\SmartTable\Exception\Map\MapInvalidException;
use Mifrial\Core\SmartTable\Exception\Row\ReferenceConstraintException;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Строки outbox `card_table_delivery`: запись в транзакции мутации, чтение хвоста.
 */
final class CardTableDeliveryRepository
{
    /**
     * Создаёт репозиторий.
     *
     * @param IOpenedRecords $recordStore Строки таблицы доставки.
     * @param CardTableDeliveryKeys $keys Валидатор ключей.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $recordStore,
        private readonly CardTableDeliveryKeys $keys = new CardTableDeliveryKeys(),
    ) {
    }

    /**
     * Пишет строку outbox; ошибка откатывает транзакцию вызывающего.
     *
     * @param int $tableId Стол.
     * @param int $version Версия стола после коммита.
     * @param array<int, mixed> $keys Сырые ключи команды.
     *
     * @return void
     *
     * @throws CardInvalidException Если ключи или поле недопустимы.
     */
    public function add(int $tableId, int $version, array $keys): void
    {
        $normalized = $this->keys->normalize($keys);
        if ($normalized === [] || $tableId < 1 || $version < 1) {
            throw new CardInvalidException('Card table delivery keys are invalid');
        }

        try {
            $this->recordStore->add([
                'table_id' => $tableId,
                'version' => $version,
                'keys' => $normalized,
            ]);
        } catch (
            FieldInvalidException | MapInvalidException | ReferenceConstraintException
            | UniqueConstraintException | RowWriteFailedException $exception
        ) {
            throw new CardInvalidException('Card table delivery field is invalid', $exception);
        }
    }

    /**
     * Максимальный курсор стола или 0.
     *
     * @param int $tableId Стол.
     *
     * @return int Курсор.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public function getMaxCursor(int $tableId): int
    {
        $rows = $this->getRows(
            new FilterGroup('AND', [new FilterCondition('table_id', '=', $tableId)]),
            ['id' => 'DESC'],
            1,
        );
        if ($rows === []) {
            return 0;
        }

        return $rows[0]->getId();
    }

    /**
     * Хвост строк строго после курсора.
     *
     * @param int $tableId Стол.
     * @param int $afterCursor Нижняя граница.
     * @param int $limit Потолок строк.
     *
     * @return array<int, CardTableDeliveryRecord> Строки по возрастанию id.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public function getAfter(int $tableId, int $afterCursor, int $limit = 500): array
    {
        $conditions = [new FilterCondition('table_id', '=', $tableId)];
        if ($afterCursor >= 1) {
            $conditions[] = new FilterCondition('id', '>', $afterCursor);
        }

        return $this->getRows(
            new FilterGroup('AND', $conditions),
            ['id' => 'ASC'],
            max(1, min(500, $limit)),
        );
    }

    /**
     * Читает и мапит строки с фильтром.
     *
     * @param FilterGroup $filter Фильтр.
     * @param array<string, string> $sort Сортировка.
     * @param int $limit Лимит.
     *
     * @return array<int, CardTableDeliveryRecord> Записи.
     *
     * @throws CardInvalidException Если запрос или строка битые.
     */
    private function getRows(FilterGroup $filter, array $sort, int $limit): array
    {
        try {
            $result = $this->recordStore->getList(new ListQuery($filter, $sort, $limit, 0, false, null));
        } catch (FieldInvalidException | MapInvalidException $exception) {
            throw new CardInvalidException('Card table delivery list is invalid', $exception);
        }

        return array_map(
            static fn (array $row): CardTableDeliveryRecord => CardTableDeliveryRecord::fromNormalized($row),
            $result->rows(),
        );
    }
}
