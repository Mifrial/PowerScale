<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneGetPieces.
 */
final class GetGameScenePiecesInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param array<mixed>|null $ids Только эти фигуры или null — все.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly ?array $ids = null,
    ) {
    }
}
