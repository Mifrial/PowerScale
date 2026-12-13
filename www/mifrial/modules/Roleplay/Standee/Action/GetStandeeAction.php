<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\GetStandeeInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Набор по id.
 */
final class GetStandeeAction implements IActionHandler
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
     * @param GetStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(GetStandeeInput $input): array
    {
        return $this->http->get($input);
    }
}
