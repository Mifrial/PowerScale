<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Interface\Service;

/**
 * Игровая область бестиария. Реализацию даёт Game (инверсия зависимостей).
 */
interface IBestiaryGameScope
{
    /**
     * Пользователь — ведущий игры.
     *
     * @param int $gameId Игра.
     * @param int $userId Пользователь.
     *
     * @return bool true, если ведущий.
     */
    public function isGameEditor(int $gameId, int $userId): bool;

    /**
     * Игра не завершена: доработки ещё открыты.
     *
     * @param int $gameId Игра.
     *
     * @return bool true, если игра открыта.
     */
    public function isGameOpen(int $gameId): bool;

    /**
     * Мир и ревизия правил игры.
     *
     * @param int $gameId Игра.
     *
     * @return array{spaceId: int, spaceCode: string, revision: int}|null Метки или null, если игры нет.
     */
    public function gameRules(int $gameId): ?array;
}
