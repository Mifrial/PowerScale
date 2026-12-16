<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\SetGameSceneFogOptionsInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Обработчик действия тумана войны.
 */
final class SetGameSceneFogOptionsAction implements IActionHandler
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
     * @param SetGameSceneFogOptionsInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(SetGameSceneFogOptionsInput $input): array
    {
        return $this->sceneHttp->setFogOptions($input);
    }
}
