<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Слот вёрстки карты в фиксированной раскладке.
 */
enum CardLayoutBlock: string
{
    case HEADER = 'header';
    case ART = 'art';
    case STATS = 'stats';
    case TAGS = 'tags';
    case BODY = 'body';
    case FOOTER = 'footer';
}
