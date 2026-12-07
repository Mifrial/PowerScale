<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Service;

/**
 * Допустимые значения визуального декора.
 *
 * Набор задаёт, какие символы рассыпаются по полигону и какое покрытие у
 * дороги. Декор рисуется только на клиенте и не участвует в маршруте.
 */
final class MapDecor
{
    /**
     * Наборы символов.
     */
    public const SETS = ['grass', 'tree', 'pine', 'field', 'meadow', 'mixed', 'thicket', 'felling', 'burnt'];

    /**
     * Покрытия дороги.
     */
    public const ROADS = ['dirt', 'paved'];

    /**
     * Максимальная плотность: символов на 10 000 px².
     */
    public const DENSITY_MAX = 200;

    /**
     * Минимальный масштаб символа, %.
     */
    public const SCALE_MIN = 40;

    /**
     * Максимальный масштаб символа, %.
     */
    public const SCALE_MAX = 250;

    /**
     * Максимальный разброс позиции, %.
     */
    public const JITTER_MAX = 100;

    /**
     * Максимальное зерно раскладки.
     */
    public const SEED_MAX = 1000000;

    /**
     * Максимальная плотность засева: спрайтов на 10 000 px².
     */
    public const SEEDING_DENSITY_MAX = 200;

    /**
     * Максимум разных спрайтов в смеси засева.
     */
    public const SEEDING_SPRITES_MAX = 8;

    /**
     * Режимы теней деревьев засева.
     */
    public const SEEDING_SHADOWS = ['edge', 'all', 'none'];
}
