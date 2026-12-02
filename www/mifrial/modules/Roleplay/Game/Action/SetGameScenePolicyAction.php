<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePolicyInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Меняет политику игровой сцены.
 */
final class SetGameScenePolicyAction implements IActionHandler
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
     * Меняет политику.
     *
     * @param SetGameScenePolicyInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameScenePolicyInput $input): array
    {
        return $this->sceneHttp->setPolicy($input);
    }
}
