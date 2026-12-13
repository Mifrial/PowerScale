<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Standee\Dto\Action\SetStandeeFrameInput;
use Mifrial\Roleplay\Standee\Service\StandeeHttpService;

/**
 * Привязка готового ассета кадра.
 */
final class SetStandeeFrameAction implements IActionHandler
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
     * @param SetStandeeFrameInput $input JSON.
     *
     * @return array<string, mixed> Набор.
     */
    public function handle(SetStandeeFrameInput $input): array
    {
        return $this->http->setFrame($input);
    }
}
