<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Enum;

/**
 * Режим темы: светлый или тёмный.
 */
enum ThemeMode: string
{
    case Light = 'light';
    case Dark = 'dark';
}
