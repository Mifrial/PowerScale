<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Constant;

/**
 * Лимиты полей и страниц определения карты.
 */
final class CardDefinitionLimits
{
    public const NAME_MAX = 255;

    public const TEXT_MAX = 4000;

    public const HTML_MAX = 20000;

    public const TAGS_MAX_COUNT = 128;

    public const TAGS_MAX_LENGTH = 64;

    public const DEFAULT_PAGE_LIMIT = 50;

    public const MAX_PAGE_LIMIT = 100;

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
