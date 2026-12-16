<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use Closure;
use LogicException;
use Mifrial\Core\SmartTable\Dto\AggregateQuery;
use Mifrial\Core\SmartTable\Dto\AggregateResult;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Dto\ListResult;
use Mifrial\Core\SmartTable\Interface\Service\IOpenedRecords;

/**
 * Прокси строк с однократным хуком перед getList (межпоточные гонки в тестах).
 */
final class HookOpenedRecords implements IOpenedRecords
{
    private bool $fired = false;

    /**
     * Создаёт прокси.
     *
     * @param IOpenedRecords $inner Настоящие строки.
     * @param Closure $hook Хук перед первым getList.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedRecords $inner,
        private readonly Closure $hook,
    ) {
    }

    /**
     * @param array<string, mixed> $values Поля.
     *
     * @return int Id.
     */
    public function add(array $values): int
    {
        return $this->inner->add($values);
    }

    /**
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, int> Id.
     */
    public function addMany(array $rows): array
    {
        return $this->inner->addMany($rows);
    }

    /**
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
     * @param int $rowId Id.
     *
     * @return void
     */
    public function delete(int $rowId): void
    {
        $this->inner->delete($rowId);
    }

    /**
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
     * @param ListQuery $listQuery Запрос.
     * @param int|null $cacheTtl TTL.
     *
     * @return ListResult Результат.
     */
    public function getList(ListQuery $listQuery, ?int $cacheTtl = null): ListResult
    {
        if (!$this->fired) {
            $this->fired = true;
            ($this->hook)();
        }

        return $this->inner->getList($listQuery, $cacheTtl);
    }

    /**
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
