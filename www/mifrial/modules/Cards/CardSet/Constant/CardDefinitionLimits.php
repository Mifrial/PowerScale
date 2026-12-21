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

    public const TOKENS_MAX_COUNT = 32;

    public const DEFAULT_PAGE_LIMIT = 50;

    public const MAX_PAGE_LIMIT = 100;

    public const IMAGE_SCALE_MIN = 1.0;

    public const IMAGE_SCALE_MAX = 4.0;

    public const IMAGE_OFFSET_MIN = -2.0;

    public const IMAGE_OFFSET_MAX = 2.0;

    public const STARTING_CARDS_MAX = 64;

    public const REQUIRED_CARDS_MAX = 64;

    public const STARTING_COUNTERS_MAX = 64;

    public const STARTING_COUNT_MAX = 1000;

    public const COUNTER_TYPE_MAX = 64;

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
