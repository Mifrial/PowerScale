<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;

/**
 * Фильтр живых и мёртвых NPC в списках и счётчиках папок.
 */
final class GameNpcLifeStatus
{
    public const ALL = 'all';

    public const ALIVE = 'alive';

    public const DEAD = 'dead';

    /**
     * Проверяет и нормализует значение фильтра.
     *
     * @param string $status Значение из входа.
     *
     * @return string all, alive или dead.
     *
     * @throws ActionException INVALID_PARAMS.
     */
    public static function normalize(string $status): string
    {
        if (!in_array($status, [self::ALL, self::ALIVE, self::DEAD], true)) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: lifeStatus');
        }

        return $status;
    }

    /**
     * Подходит ли строка фильтру.
     *
     * @param bool $dead Мёртв ли NPC.
     * @param string $status Нормализованный фильтр.
     *
     * @return bool Признак допуска.
     */
    public static function matches(bool $dead, string $status): bool
    {
        return match ($status) {
            self::ALIVE => !$dead,
            self::DEAD => $dead,
            default => true,
        };
    }
}
