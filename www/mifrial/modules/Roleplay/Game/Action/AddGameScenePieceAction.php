<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\AddGameScenePieceInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Добавляет фигуру в сцену.
 */
final class AddGameScenePieceAction implements IActionHandler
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
     * Добавляет фигуру.
     *
     * @param AddGameScenePieceInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(AddGameScenePieceInput $input): array
    {
        return $this->sceneHttp->addPiece($input);
    }
}
