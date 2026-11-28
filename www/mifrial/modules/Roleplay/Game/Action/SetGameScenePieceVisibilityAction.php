<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameScenePieceVisibilityInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Скрывает или показывает фигуру.
 */
final class SetGameScenePieceVisibilityAction implements IActionHandler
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
     * Меняет видимость.
     *
     * @param SetGameScenePieceVisibilityInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameScenePieceVisibilityInput $input): array
    {
        return $this->sceneHttp->setPieceVisibility($input);
    }
}
