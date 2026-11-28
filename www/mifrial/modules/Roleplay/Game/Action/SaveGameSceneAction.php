<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SaveGameSceneInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Сохраняет геометрию игровой сцены.
 */
final class SaveGameSceneAction implements IActionHandler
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
     * Сохраняет снимок.
     *
     * @param SaveGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SaveGameSceneInput $input): array
    {
        return $this->sceneHttp->save($input);
    }
}
