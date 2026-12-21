<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\SetPageThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Назначение темы странице.
 */
final class SetPageThemeAction implements IActionHandler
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
     * Возвращает записанную пару страница-тема.
     *
     * @param SetPageThemeInput $input Страница и ссылка.
     *
     * @return array{pageKey: string, themeRef: string} Записанная пара.
     */
    public function handle(SetPageThemeInput $input): array
    {
        return $this->themeHttpService->setPageTheme($input);
    }
}
