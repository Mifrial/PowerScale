<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\UpdateThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Обновление темы.
 */
final class UpdateThemeAction implements IActionHandler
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
     * Возвращает обновлённую тему.
     *
     * @param UpdateThemeInput $input Поля.
     *
     * @return array<string, mixed> JSON темы.
     */
    public function handle(UpdateThemeInput $input): array
    {
        return $this->themeHttpService->update($input);
    }
}
