<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameScenesInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Список сцен игры.
 */
final class GetGameScenesAction implements IActionHandler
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
     * Читает сцены.
     *
     * @param GetGameScenesInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameScenesInput $input): array
    {
        return $this->sceneHttp->list($input);
    }
}
