<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\RemoveGameScenePieceInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Убирает фигуру со сцены.
 */
final class RemoveGameScenePieceAction implements IActionHandler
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
     * Убирает фигуру.
     *
     * @param RemoveGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(RemoveGameScenePieceInput $input): array
    {
        return $this->sceneHttp->removePiece($input);
    }
}
