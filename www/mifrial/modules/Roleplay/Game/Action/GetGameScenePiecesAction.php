<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameScenePiecesInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Читает фигуры игровой сцены.
 */
final class GetGameScenePiecesAction implements IActionHandler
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
     * Читает фигуры.
     *
     * @param GetGameScenePiecesInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameScenePiecesInput $input): array
    {
        return $this->sceneHttp->pieces($input);
    }
}
