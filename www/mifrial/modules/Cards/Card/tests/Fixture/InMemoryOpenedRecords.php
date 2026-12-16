<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Tests\Fixture;

use LogicException;
use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\AggregateResult;
use Mifrial\Core\SmartTable\Dto\FilterCondition;
use Mifrial\Core\SmartTable\Dto\FilterGroup;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Row\RowNotFoundException;
use Mifrial\Core\SmartTable\Exception\Row\UniqueConstraintException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * In-memory строки для unit-тестов сервисов Cards.
 */
final class InMemoryOpenedRecords implements IOpenedRecords
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $rows = [];

    private int $nextId = 1;

    /**
     * Создаёт хранилище.
     *
     * @param array<int, array<string, mixed>> $rows Начальные строки.
     *
     * @return void
     */
    public function __construct(array $rows = [])
    {
        foreach ($rows as $row) {
            $id = $row['id'] ?? $this->nextId;
            if (is_int($id)) {
                $row['id'] = $id;
                $this->rows[$id] = $row;
                $this->nextId = max($this->nextId, $id + 1);
            }
        }
    }

    /**
     * Добавляет строку.
     *
     * @param array<string, mixed> $values Поля.
     *
     * @return int Id.
     */
    public function add(array $values): int
    {
        $id = $this->nextId++;
        $values['id'] = $id;
        if (isset($values['code'])) {
            foreach ($this->rows as $row) {
                if (($row['code'] ?? null) === $values['code']) {
                    throw new UniqueConstraintException();
                }
            }
        }

        $this->rows[$id] = $values;

        return $id;
    }

    /**
     * Не используется.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Id.
     */
    public function addMany(array $rows): array
    {
        return array_map(fn (array $row): int => $this->add($row), $rows);
    }

    /**
     * Обновляет строку.
     *
     * @param int $rowId Id.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $rowId, array $values): void
    {
        if (!isset($this->rows[$rowId])) {
            throw new RowNotFoundException();
        }

        $this->rows[$rowId] = array_merge($this->rows[$rowId], $values);
    }

    /**
     * Удаляет строку.
     *
     * @param int $rowId Id.
     *
     * @return void
     */
    public function delete(int $rowId): void
    {
        unset($this->rows[$rowId]);
    }

    /**
     * Строка по id.
     *
     * @param int $rowId Id.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getById(int $rowId, ?int $cacheTtl = null): ?array
    {
        return $this->rows[$rowId] ?? null;
    }

    /**
     * Список с сортировкой и страницей.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return ListResult Страница.
     */
    public function getList(ListQuery $listQuery, ?int $cacheTtl = null): ListResult
    {
        $rows = array_values(array_filter(
            $this->rows,
            fn (array $row): bool => $this->matches($row, $listQuery->filter()),
        ));
        foreach (array_reverse($listQuery->sort(), true) as $fieldName => $direction) {
            usort($rows, static function (array $left, array $right) use ($fieldName, $direction): int {
                $comparison = ($left[$fieldName] ?? null) <=> ($right[$fieldName] ?? null);

                return strtolower($direction) === 'desc' ? -$comparison : $comparison;
            });
        }

        $total = $listQuery->countTotal() ? count($rows) : null;
        $page = array_slice($rows, $listQuery->offset(), $listQuery->limit());

        return new ListResult($page, $total);
    }

    /**
     * Уникальная строка по фильтру.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getUnique(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        foreach ($this->rows as $row) {
            if ($this->matches($row, $listQuery->filter())) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Первая строка по фильтру.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getFirst(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        return $this->getUnique($listQuery, $cacheTtl);
    }

    /**
     * Не используется.
     *
     * @param AggregateQuery $aggregateQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return AggregateResult Агрегат.
     */
    public function aggregate(AggregateQuery $aggregateQuery, ?int $cacheTtl = null): AggregateResult
    {
        throw new LogicException('aggregate is unused');
    }

    /**
     * Проверяет условие фильтра.
     *
     * @param array<string, mixed> $row Строка.
     * @param FilterGroup|null $filter Фильтр.
     *
     * @return bool true, если подходит.
     */
    private function matches(array $row, ?FilterGroup $filter): bool
    {
        if (!$filter instanceof FilterGroup) {
            return true;
        }

        $results = [];
        foreach ($filter->children() as $child) {
            if ($child instanceof FilterGroup) {
                $results[] = $this->matches($row, $child);
                continue;
            }

            if ($child instanceof FilterCondition) {
                $results[] = $this->matchesCondition($row, $child);
            }
        }

        return $filter->logic() === 'OR' ? in_array(true, $results, true) : !in_array(false, $results, true);
    }

    /**
     * Проверяет одно условие.
     *
     * @param array<string, mixed> $row Строка.
     * @param FilterCondition $condition Условие.
     *
     * @return bool true, если подходит.
     */
    private function matchesCondition(array $row, FilterCondition $condition): bool
    {
        $actual = $row[$condition->fieldName()] ?? null;
        $operand = $condition->operand();

        return match ($condition->operator()) {
            '=', '' => is_array($operand) ? in_array($actual, $operand, true) : $actual === $operand,
            '%' => is_string($actual) && is_string($operand)
                && str_contains($actual, trim($operand, '%')),
            '>' => $actual > $operand,
            default => false,
        };
    }
}
