<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\DisableStandeeInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Отключение набора.
 */
final class DisableStandeeAction implements IActionHandler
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
     * Выключает набор.
     *
     * @param DisableStandeeInput $input JSON.
     *
     * @return null Успех.
     */
    public function handle(DisableStandeeInput $input): null
    {
        return $this->http->disable($input->packId);
    }
}
