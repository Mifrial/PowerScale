<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneGetGeometry.
 */
final class GetGameSceneGeometryInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
    ) {
    }
}
