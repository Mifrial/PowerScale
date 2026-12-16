<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Constant;

/**
 * Лимиты разделов справочника правил игр.
 */
final class CardGuideLimits
{
    public const TITLE_MAX = 255;

    public const HTML_MAX = 100000;

    public const POSITION_MAX = 1000000;

    public const ANCHOR_PREFIX = 'section-';

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
