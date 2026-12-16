<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use LogicException;
use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\AggregateResult;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Exception\Row\RowWriteFailedException;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Хранилище, падающее на записи: проверка отката outbox в транзакциях.
 */
final class ThrowingOpenedRecords implements IOpenedRecords
{
    /**
     * @param array<string, mixed> $values Поля.
     *
     * @return int Id.
     */
    public function add(array $values): int
    {
        unset($values);
        throw new RowWriteFailedException();
    }

    /**
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Id.
     */
    public function addMany(array $rows): array
    {
        unset($rows);
        throw new RowWriteFailedException();
    }

    /**
     * @param int $rowId Id.
     * @param array<string, mixed> $values Поля.
     *
     * @return void
     */
    public function update(int $rowId, array $values): void
    {
        unset($rowId, $values);
    }

    /**
     * @param int $rowId Id.
     *
     * @return void
     */
    public function delete(int $rowId): void
    {
        unset($rowId);
    }

    /**
     * @param int $rowId Id.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getById(int $rowId, ?int $cacheTtl = null): ?array
    {
        unset($rowId, $cacheTtl);

        return null;
    }

    /**
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return ListResult Результат.
     */
    public function getList(ListQuery $listQuery, ?int $cacheTtl = null): ListResult
    {
        unset($listQuery, $cacheTtl);

        return new ListResult([], 0);
    }

    /**
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getUnique(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        unset($listQuery, $cacheTtl);

        return null;
    }

    /**
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return array<string, mixed>|null Строка.
     */
    public function getFirst(ListQuery $listQuery, ?int $cacheTtl = null): ?array
    {
        unset($listQuery, $cacheTtl);

        return null;
    }

    /**
     * @param AggregateQuery $aggregateQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return AggregateResult Результат.
     */
    public function aggregate(AggregateQuery $aggregateQuery, ?int $cacheTtl = null): AggregateResult
    {
        unset($aggregateQuery, $cacheTtl);
        throw new LogicException('aggregate is unused');
    }
}
