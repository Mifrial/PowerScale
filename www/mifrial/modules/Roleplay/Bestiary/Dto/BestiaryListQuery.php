<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Плоский фильтр: каждое поле — отдельный параметр HTTP-запроса.

namespace Mifrial\Roleplay\Bestiary\Dto;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Фильтр списка доступных существ.
 */
final class BestiaryListQuery
{
    private const MAX_LIMIT = 100;

    /**
     * Собирает фильтр.
     *
     * @param string|null $scope Область или null.
     * @param int|null $ownerId Владелец для личной области.
     * @param int|null $gameId Игра для игровой области.
     * @param string|null $query Подстрока имени.
     * @param int $cursor Последний виденный id.
     * @param int $limit Размер страницы.
     * @param array<int, string> $tagCodes Нормализованные коды тегов (AND).
     *
     * @return void
     *
     * @throws BestiaryInvalidException Если границы недопустимы.
     */
    public function __construct(
        public readonly ?string $scope,
        public readonly ?int $ownerId,
        public readonly ?int $gameId,
        public readonly ?string $query,
        public readonly int $cursor,
        public readonly int $limit,
        public readonly array $tagCodes = [],
    ) {
        if ($cursor < 0 || $limit < 1 || $limit > self::MAX_LIMIT) {
            throw new BestiaryInvalidException('Creature page bounds are invalid');
        }
    }

    /**
     * LIKE-шаблон имени или null.
     *
     * @return string|null Шаблон.
     */
    public function nameLike(): ?string
    {
        $query = $this->query;
        if ($query === null || trim($query) === '') {
            return null;
        }

        return '%' . trim($query) . '%';
    }
}
