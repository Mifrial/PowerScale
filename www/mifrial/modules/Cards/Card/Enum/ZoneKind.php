<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Вид игровой зоны в манифесте режима.
 */
enum ZoneKind: string
{
    case DECK = 'deck';
    case HAND = 'hand';
    case GRAVEYARD = 'graveyard';
    case EXILE = 'exile';
    case BATTLEFIELD = 'battlefield';
    case STACK = 'stack';
    case STORAGE = 'storage';
}
