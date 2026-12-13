<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\SetStandeeListedInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Показ или снятие набора из выбора.
 */
final class SetStandeeListedAction implements IActionHandler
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
     * @param SetStandeeListedInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(SetStandeeListedInput $input): array
    {
        return $this->http->setListed($input);
    }
}
