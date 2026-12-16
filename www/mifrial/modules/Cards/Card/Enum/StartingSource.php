<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Источник стартового наполнения зоны.
 */
enum StartingSource: string
{
    case NONE = 'none';
    case SEAT_DECK = 'seatDeck';
    case DRAW_FROM_DECK = 'drawFromDeck';
    case MANUAL = 'manual';
}
