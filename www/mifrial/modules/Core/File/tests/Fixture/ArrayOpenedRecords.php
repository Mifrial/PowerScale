<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Tests\Fixture;

use LogicException;
use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\AggregateResult;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Минимальные in-memory строки для unit-тестов File.
 */
final class ArrayOpenedRecords implements IOpenedRecords
{
    /**
     * @param array<int, array<string, mixed>> $rows Строки по id.
     *
     * @return void
     */
    public function __construct(
        private readonly array $rows = [],
    ) {
    }

    /**
     * Не используется.
     *
     * @param array<string, mixed> $values Поля.
     *
     * @return int Id.
     */
    public function add(array $values): int
    {
        throw new LogicException('add is unused');
    }

    /**
     * Не используется.
     *
     * @param array<int, array<string, mixed>> $rows Ряды.
     *
     * @return array<int, int> Id.
     */
    public function addMany(array $rows): array
    {
        throw new LogicException('addMany is unused');
    }

    /**
     * Не используется.
     *
     * @param int $rowId Id.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $rowId, array $values): void
    {
        throw new LogicException('update is unused');
    }

    /**
     * Не используется.
     *
     * @param int $rowId Id.
     *
     * @return void
     */
    public function delete(int $rowId): void
    {
        throw new LogicException('delete is unused');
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
     * Не используется.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return ListResult Страница.
     */
    public function getList(ListQuery $listQuery, ?int $cacheTtl = null): ListResult
    {
        throw new LogicException('getList is unused');
    }

    /**
     * Не используется.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getUnique(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        throw new LogicException('getUnique is unused');
    }

    /**
     * Не используется.
     *
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getFirst(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        throw new LogicException('getFirst is unused');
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
}
