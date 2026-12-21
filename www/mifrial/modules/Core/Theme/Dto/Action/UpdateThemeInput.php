<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Обновление темы: null — поле не менять.
 */
final class UpdateThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.update.
     *
     * @param int $themeId Тема.
     * @param string|null $title Новое название.
     * @param array<string, mixed>|null $seeds Новые seed-данные.
     *
     * @return void
     */
    public function __construct(
        public readonly int $themeId,
        public readonly ?string $title = null,
        public readonly ?array $seeds = null,
    ) {
    }
}
