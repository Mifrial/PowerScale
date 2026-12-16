<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Enum;

/**
 * Видимость содержимого зоны.
 */
enum ZoneVisibility: string
{
    case PUBLIC = 'public';
    case PRIVATE = 'private';
}
