<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\DeleteThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Удаление темы.
 */
final class DeleteThemeAction implements IActionHandler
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
     * Возвращает подтверждение удаления.
     *
     * @param DeleteThemeInput $input Тема.
     *
     * @return array{deleted: true, themeRef: string} Подтверждение.
     */
    public function handle(DeleteThemeInput $input): array
    {
        return $this->themeHttpService->delete($input);
    }
}
