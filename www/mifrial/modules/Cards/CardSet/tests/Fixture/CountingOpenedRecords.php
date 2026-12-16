<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Tests\Fixture;

use Mifrial\Cards\Card\Tests\Fixture\InMemoryOpenedRecords;
use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\AggregateResult;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * In-memory строки со счётчиками вызовов getList.
 */
final class CountingOpenedRecords implements IOpenedRecords
{
    public int $getListCalls = 0;

    /**
     * @var array<int, int>
     */
    public array $getListLimits = [];

    private readonly InMemoryOpenedRecords $inner;

    /**
     * Создаёт хранилище со счётчиками.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return void
     */
    public function __construct(array $rows = [])
    {
        $this->inner = new InMemoryOpenedRecords($rows);
    }

    /**
     * Делегирует добавление.
     *
     * @param array<string, mixed> $values Поля.
     *
     * @return int Id.
     */
    public function add(array $values): int
    {
        return $this->inner->add($values);
    }

    /**
     * Делегирует массовое добавление.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Id.
     */
    public function addMany(array $rows): array
    {
        return $this->inner->addMany($rows);
    }

    /**
     * Делегирует обновление.
     *
     * @param int $rowId Id.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $rowId, array $values): void
    {
        $this->inner->update($rowId, $values);
    }

    /**
     * Делегирует удаление.
     *
     * @param int $rowId Id.
     *
     * @return void
     */
    public function delete(int $rowId): void
    {
        $this->inner->delete($rowId);
    }

    /**
     * Делегирует чтение строки.
     *
     * @param int $rowId Id.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getById(int $rowId, ?int $cacheTtl = null): ?array
    {
        return $this->inner->getById($rowId, $cacheTtl);
    }

    /**
     * Делегирует список и считает вызовы.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return ListResult Результат.
     */
    public function getList(ListQuery $listQuery, ?int $cacheTtl = null): ListResult
    {
        ++$this->getListCalls;
        $this->getListLimits[] = $listQuery->limit();

        return $this->inner->getList($listQuery, $cacheTtl);
    }

    /**
     * Делегирует уникальную строку.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getUnique(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        return $this->inner->getUnique($listQuery, $cacheTtl);
    }

    /**
     * Делегирует первую строку.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getFirst(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        return $this->inner->getFirst($listQuery, $cacheTtl);
    }

    /**
     * Делегирует агрегат.
     *
     * @param AggregateQuery $aggregateQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return AggregateResult Результат.
     */
    public function aggregate(AggregateQuery $aggregateQuery, ?int $cacheTtl = null): AggregateResult
    {
        return $this->inner->aggregate($aggregateQuery, $cacheTtl);
    }
}
