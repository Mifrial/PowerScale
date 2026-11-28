<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetCurrentGameSceneInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Делает сцену текущей.
 */
final class SetCurrentGameSceneAction implements IActionHandler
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
     * Делает текущей.
     *
     * @param SetCurrentGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetCurrentGameSceneInput $input): array
    {
        return $this->sceneHttp->setCurrent($input);
    }
}
