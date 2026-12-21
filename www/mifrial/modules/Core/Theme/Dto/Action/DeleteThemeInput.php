<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Удаление темы.
 */
final class DeleteThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.delete.
     *
     * @param int $themeId Тема.
     *
     * @return void
     */
    public function __construct(
        public readonly int $themeId,
    ) {
    }
}
