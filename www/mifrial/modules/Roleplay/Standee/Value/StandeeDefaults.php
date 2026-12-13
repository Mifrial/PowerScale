<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Value;

/**
 * Геометрия нового набора до загрузки кадров.
 *
 * Совпадает с уже собранным человеческим набором `dragonborn`, поэтому
 * первая загрузка готовых кадров не требует ручной подгонки.
 */
final class StandeeDefaults
{
    public const CANVAS_WIDTH = 208;

    public const CANVAS_HEIGHT = 200;

    public const ANCHOR_X = 104;

    public const ANCHOR_Y = 192;

    public const DESIGN_HEIGHT = 180;

    public const OFFSET_X = 0;

    public const OFFSET_Y = 0;

    public const SCALE = 100;

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
