<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto;

/**
 * Фильтр списка паков.
 */
final class BestiaryPackQuery
{
    /**
     * Собирает фильтр.
     *
     * @param string $scope Область.
     * @param int|null $ownerId Владелец для personal.
     * @param string|null $query Поиск по имени/коду.
     * @param int $cursor Курсор.
     * @param int $limit Предел.
     *
     * @return void
     */
    public function __construct(
        public readonly string $scope,
        public readonly ?int $ownerId,
        public readonly ?string $query,
        public readonly int $cursor,
        public readonly int $limit,
    ) {
    }

    /**
     * LIKE-шаблон поиска по имени/коду или null.
     *
     * @return string|null Шаблон.
     */
    public function queryLike(): ?string
    {
        $query = $this->query;
        if ($query === null || trim($query) === '') {
            return null;
        }

        return '%' . trim($query) . '%';
    }
}
