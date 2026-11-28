<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneStateInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Читает состояние игровой сцены.
 */
final class GetGameSceneStateAction implements IActionHandler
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
     * Читает состояние.
     *
     * @param GetGameSceneStateInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameSceneStateInput $input): array
    {
        return $this->sceneHttp->state($input);
    }
}
