<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\ResetGameSceneFogInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Обработчик действия тумана войны.
 */
final class ResetGameSceneFogAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param GameSceneHttp $sceneHttp Сценарий.
     *
     * @return void
     */
    public function __construct(private readonly GameSceneHttp $sceneHttp)
    {
    }

    /**
     * Выполняет действие.
     *
     * @param ResetGameSceneFogInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(ResetGameSceneFogInput $input): array
    {
        return $this->sceneHttp->resetFog($input);
    }
}
