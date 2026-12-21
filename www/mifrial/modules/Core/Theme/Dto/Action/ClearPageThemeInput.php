<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Снятие темы страницы.
 */
final class ClearPageThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.clearPageTheme.
     *
     * @param string $pageKey Ключ страницы.
     *
     * @return void
     */
    public function __construct(
        public readonly string $pageKey,
    ) {
    }
}
