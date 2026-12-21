<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Тема по умолчанию: ключ обязателен, значение может быть null.
 */
final class SetDefaultThemeInput implements IActionInput
{
    /**
     * Собирает вход theme.setDefault.
     *
     * @param string|null $themeRef Ссылка на тему или null.
     *
     * @return void
     */
    public function __construct(
        public readonly ?string $themeRef,
    ) {
    }
}
