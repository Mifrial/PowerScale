<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Назначение темы страницы.
 */
final class SetPageThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.setPageTheme.
     *
     * @param string $pageKey Ключ страницы.
     * @param string $themeRef Ссылка на тему.
     *
     * @return void
     */
    public function __construct(
        public readonly string $pageKey,
        public readonly string $themeRef,
    ) {
    }
}
