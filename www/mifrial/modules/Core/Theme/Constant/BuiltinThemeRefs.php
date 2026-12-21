<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Constant;

/**
 * Ключи встроенных тем: зеркало реестра фронтенда.
 */
final class BuiltinThemeRefs
{
    public const LIST = ['fairy', 'shasui', 'ice-kingdom', 'gobus', 'orkhan'];

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }

    /**
     * Есть ли ключ среди встроенных тем.
     *
     * @param string $themeRef Ключ темы.
     *
     * @return bool true, если ключ известен.
     */
    public static function contains(string $themeRef): bool
    {
        return in_array($themeRef, self::LIST, true);
    }
}
