<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\FindStandeePageInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Страница наборов.
 */
final class FindStandeePageAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param StandeeHttpService $http Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly StandeeHttpService $http,
    ) {
    }

    /**
     * Возвращает страницу.
     *
     * @param FindStandeePageInput $input JSON.
     *
     * @return array<string, mixed> Страница.
     */
    public function handle(FindStandeePageInput $input): array
    {
        return $this->http->findPage($input);
    }
}
