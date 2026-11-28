<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Game\Dto\Action\CopyGameSceneInput;
use Mifrial\Roleplay\Game\Service\GameSceneHttp;

/**
 * Копирует локацию в игру.
 */
final class CopyGameSceneAction implements IActionHandler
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
     * Копирует локацию.
     *
     * @param CopyGameSceneInput $input JSON.
     *
     * @return array<string, mixed> Итог.
     */
    public function handle(CopyGameSceneInput $input): array
    {
        return $this->sceneHttp->copy($input);
    }
}
