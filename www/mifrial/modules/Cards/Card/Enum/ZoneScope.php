<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Область зоны: стул игрока или общий стол.
 */
enum ZoneScope: string
{
    case SEAT = 'seat';
    case TABLE = 'table';
}
