<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneRosterInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Заменяет состав игровой сцены.
 */
final class SetGameSceneRosterAction implements IActionHandler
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
     * Заменяет состав.
     *
     * @param SetGameSceneRosterInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameSceneRosterInput $input): array
    {
        return $this->sceneHttp->setRoster($input);
    }
}
