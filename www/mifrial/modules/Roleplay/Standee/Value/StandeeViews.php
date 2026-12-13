<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Value;

/**
 * Пять базовых видов кадра моделек.
 */
final class StandeeViews
{
    public const FRONT = 'front';

    public const FRONT34 = 'front34';

    public const SIDE = 'side';

    public const BACK34 = 'back34';

    public const BACK = 'back';

    /**
     * Все виды в порядке отображения.
     *
     * @var array<int, string>
     */
    public const ALL = [
        self::FRONT,
        self::FRONT34,
        self::SIDE,
        self::BACK34,
        self::BACK,
    ];

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
