<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\MoveGameScenePieceInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Двигает фигуру сцены.
 */
final class MoveGameScenePieceAction implements IActionHandler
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
     * Двигает фигуру.
     *
     * @param MoveGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(MoveGameScenePieceInput $input): array
    {
        return $this->sceneHttp->movePiece($input);
    }
}
