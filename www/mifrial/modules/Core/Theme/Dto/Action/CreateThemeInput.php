<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Создание темы.
 */
final class CreateThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.create.
     *
     * @param string $title Название.
     * @param array<string, mixed> $seeds Seed-данные.
     *
     * @return void
     */
    public function __construct(
        public readonly string $title,
        public readonly array $seeds,
    ) {
    }
}
