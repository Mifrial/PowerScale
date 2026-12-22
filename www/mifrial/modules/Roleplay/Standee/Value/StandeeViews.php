<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Value;

/**
 * Виды кадров моделек: пять обязательных и три для зеркальных секторов.
 */
final class StandeeViews
{
    public const FRONT = 'front';

    public const FRONT34 = 'front34';

    public const SIDE = 'side';

    public const BACK34 = 'back34';

    public const BACK = 'back';

    public const FRONT34_MIRROR = 'front34Mirror';

    public const SIDE_MIRROR = 'sideMirror';

    public const BACK34_MIRROR = 'back34Mirror';

    /**
     * Пять видов, без которых набор нельзя включать.
     *
     * @var array<int, string>
     */
    public const REQUIRED = [
        self::FRONT,
        self::FRONT34,
        self::SIDE,
        self::BACK34,
        self::BACK,
    ];

    /**
     * Кадры для секторов, которые без них рисуются зеркалом. Необязательны.
     *
     * @var array<int, string>
     */
    public const MIRRORED = [
        self::FRONT34_MIRROR,
        self::SIDE_MIRROR,
        self::BACK34_MIRROR,
    ];

    /**
     * Все допустимые коды кадров в порядке отображения.
     *
     * @var array<int, string>
     */
    public const ALL = [
        self::FRONT,
        self::FRONT34,
        self::SIDE,
        self::BACK34,
        self::BACK,
        self::FRONT34_MIRROR,
        self::SIDE_MIRROR,
        self::BACK34_MIRROR,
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
