<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Слот вёрстки карты в раскладке типа.
 */
enum CardLayoutSlot: string
{
    case HEADER_RIGHT = 'headerRight';
    case ART = 'art';
    case TYPE_LINE = 'typeLine';
    case BODY = 'body';
    case CORNER = 'corner';
    case FOOTER = 'footer';
}
