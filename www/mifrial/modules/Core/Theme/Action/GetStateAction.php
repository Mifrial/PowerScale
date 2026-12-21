<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Состояние тем актора.
 */
final class GetStateAction implements IActionHandler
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
     * Возвращает состояние тем.
     *
     * @return array<string, mixed> JSON состояния.
     */
    public function handle(): array
    {
        return $this->themeHttpService->getState();
    }
}
