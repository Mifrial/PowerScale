<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneGetFog.
 */
final class GetGameSceneFogInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int|null $observerPieceId Фигура-наблюдатель ведущего или null.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly ?int $observerPieceId = null,
    ) {
    }
}
