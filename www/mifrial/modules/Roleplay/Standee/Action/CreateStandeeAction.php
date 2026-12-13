<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\CreateStandeeInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Создание набора.
 */
final class CreateStandeeAction implements IActionHandler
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
     * Возвращает набор.
     *
     * @param CreateStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(CreateStandeeInput $input): array
    {
        return $this->http->create($input);
    }
}
