<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\GetGameSceneGeometryInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Читает геометрию игровой сцены.
 */
final class GetGameSceneGeometryAction implements IActionHandler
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
     * Читает геометрию.
     *
     * @param GetGameSceneGeometryInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(GetGameSceneGeometryInput $input): array
    {
        return $this->sceneHttp->geometry($input);
    }
}
