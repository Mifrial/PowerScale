<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Core\Theme\Dto\Action\CreateThemeInput;
use Mifrial\Core\Theme\Service\ThemeHttpService;

/**
 * Создание темы.
 */
final class CreateThemeAction implements IActionHandler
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
     * Возвращает созданную тему.
     *
     * @param CreateThemeInput $input Поля.
     *
     * @return array<string, mixed> JSON темы.
     */
    public function handle(CreateThemeInput $input): array
    {
        return $this->themeHttpService->create($input);
    }
}
