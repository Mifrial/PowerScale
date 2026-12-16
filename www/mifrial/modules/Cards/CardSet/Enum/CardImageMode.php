<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Enum;

/**
 * Режим размещения основной картинки карты.
 */
enum CardImageMode: string
{
    case FULL = 'full';
    case ART = 'art';
}
