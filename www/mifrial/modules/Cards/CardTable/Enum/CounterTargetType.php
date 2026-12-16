<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Enum;

/**
 * Тип цели, к которой привязан счётчик.
 */
enum CounterTargetType: string
{
    case CARD = 'card';
    case SEAT = 'seat';
    case ZONE = 'zone';
    case TABLE = 'table';
}
