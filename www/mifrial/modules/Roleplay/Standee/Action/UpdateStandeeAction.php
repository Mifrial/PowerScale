<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\UpdateStandeeInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Правка набора.
 */
final class UpdateStandeeAction implements IActionHandler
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
     * @param UpdateStandeeInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(UpdateStandeeInput $input): array
    {
        return $this->http->update($input);
    }
}
