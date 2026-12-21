<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\SetDefaultThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Запись темы по умолчанию.
 */
final class SetDefaultThemeAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param ThemeHttpService $themeHttpService Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly ThemeHttpService $themeHttpService,
    ) {
    }

    /**
     * Возвращает записанную ссылку.
     *
     * @param SetDefaultThemeInput $input Ссылка или null.
     *
     * @return array{defaultThemeRef: string|null} Записанная ссылка.
     */
    public function handle(SetDefaultThemeInput $input): array
    {
        return $this->themeHttpService->setDefault($input);
    }
}
