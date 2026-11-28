<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePhaseInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Меняет фазу игровой сцены.
 */
final class SetGameScenePhaseAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameSceneHttp $sceneHttp Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneHttp $sceneHttp,
    ) {
    }

    /**
     * Меняет фазу.
     *
     * @param SetGameScenePhaseInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameScenePhaseInput $input): array
    {
        return $this->sceneHttp->setPhase($input);
    }
}
