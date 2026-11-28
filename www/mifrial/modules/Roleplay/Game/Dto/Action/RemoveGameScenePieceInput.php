<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneRemovePiece.
 */
final class RemoveGameScenePieceInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $pieceId Фигура.
     * @param int $expectedStateVersion Версия состояния у клиента.
     *
     * @return void
     */
    public function __construct(
        public readonly int $pieceId,
        public readonly int $expectedStateVersion,
    ) {
    }
}
