<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneRosterInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Читает состав игровой сцены.
 */
final class GetGameSceneRosterAction implements IActionHandler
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
     * Читает состав.
     *
     * @param GetGameSceneRosterInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameSceneRosterInput $input): array
    {
        return $this->sceneHttp->roster($input);
    }
}
