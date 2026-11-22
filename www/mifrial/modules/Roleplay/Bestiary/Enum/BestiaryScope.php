<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Enum;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;

/**
 * Область хранения существа.
 */
enum BestiaryScope: string
{
    case Personal = 'personal';
    case Shared = 'shared';
    case Game = 'game';

    /**
     * Разбирает значение из JSON действия.
     *
     * @param string $scope Строка `personal`, `shared` или `game`.
     *
     * @return self Область.
     *
     * @throws BestiaryInvalidException Если значение неизвестно.
     */
    public static function fromInput(string $scope): self
    {
        $parsed = self::tryFrom(trim($scope));
        if (!$parsed instanceof self) {
            throw new BestiaryInvalidException('Bestiary scope is invalid');
        }

        return $parsed;
    }
}
