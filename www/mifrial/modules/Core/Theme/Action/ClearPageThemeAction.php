<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\ClearPageThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Снятие темы страницы.
 */
final class ClearPageThemeAction implements IActionHandler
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
     * Возвращает подтверждение снятия.
     *
     * @param ClearPageThemeInput $input Страница.
     *
     * @return array{pageKey: string, cleared: true} Подтверждение.
     */
    public function handle(ClearPageThemeInput $input): array
    {
        return $this->themeHttpService->clearPageTheme($input);
    }
}
