<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Value;

/**
 * Границы и допустимые значения штампа карты.
 */
final class MapSymbol
{
    /**
     * Максимум штампов на одну карту: защита снимка от раздувания.
     */
    public const MAX_COUNT = 5000;

    /**
     * Предел мировой координаты.
     */
    public const COORDINATE_MAX = 100000;

    /**
     * Минимальный масштаб, %.
     */
    public const SCALE_MIN = 10;

    /**
     * Максимальный масштаб, %.
     */
    public const SCALE_MAX = 800;

    /**
     * Допустимые зеркала.
     */
    public const MIRRORS = ['none', 'x', 'y'];

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
