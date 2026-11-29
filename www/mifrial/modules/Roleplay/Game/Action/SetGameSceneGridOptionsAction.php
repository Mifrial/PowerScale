<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneGridOptionsInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Меняет настройки сетки игровой сцены.
 */
final class SetGameSceneGridOptionsAction implements IActionHandler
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
     * Меняет настройки.
     *
     * @param SetGameSceneGridOptionsInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameSceneGridOptionsInput $input): array
    {
        return $this->sceneHttp->setGridOptions($input);
    }
}
