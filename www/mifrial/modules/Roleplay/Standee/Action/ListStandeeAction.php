<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Каталог активных наборов.
 */
final class ListStandeeAction implements IActionHandler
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
     * Возвращает наборы.
     *
     * @return array<int, array<string, mixed>> Наборы.
     */
    public function handle(): array
    {
        return $this->http->list();
    }
}
