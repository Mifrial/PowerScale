<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Constant;

/**
 * Лимиты и размеры чтения данных тем.
 */
final class ThemeLimits
{
    public const MAX_THEMES_PER_USER = 20;

    public const TITLE_MAX_LENGTH = 255;

    public const PAGE_KEY_MAX_LENGTH = 64;

    public const THEME_REF_MAX_LENGTH = 64;

    public const SEED_SCHEMA_VERSION = 1;

    public const THEME_LIST_LIMIT = 1000;

    public const PAGE_READ_CHUNK = 10000;

    public const UPSERT_ATTEMPTS = 3;

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
