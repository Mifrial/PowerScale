<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Constant;

/**
 * Лимиты карточного стола.
 */
final class CardTableLimits
{
    public const MIN_SEATS = 2;

    public const MAX_SEATS = 6;

    public const NAME_MAX = 255;

    public const DEFAULT_PAGE_LIMIT = 50;

    public const MAX_PAGE_LIMIT = 100;

    public const MAX_COUNTER_COUNT = 1_000_000;

    public const MAX_COUNTER_DELTA = 1_000_000;

    public const COUNTER_TYPE_MAX = 64;

    public const MAX_ROUND = 1_000_000;

    public const PHASE_MAX = 64;

    public const MAX_POSITION = 1_000_000;

    public const OVERRIDE_FIELD_MAX = 64;

    public const OVERRIDE_UNTIL_MAX = 255;

    public const OVERRIDE_VALUE_MAX_DEPTH = 8;

    public const OVERRIDE_VALUE_MAX_BYTES = 65_536;

    public const DESTROY_AT_TURN_END = 'destroy_at_turn_end';

    public const TEXT_MAX = 4000;

    public const HTML_MAX = 20000;

    public const TAGS_MAX_COUNT = 128;

    public const TAGS_MAX_LENGTH = 64;

    public const LINK_KIND_MAX = 32;

    public const SHOW_HAND_MAX = 50;

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
