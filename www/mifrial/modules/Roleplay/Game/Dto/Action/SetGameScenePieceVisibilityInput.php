<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneSetPieceVisibility.
 */
final class SetGameScenePieceVisibilityInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $pieceId Фигура.
     * @param int $expectedPieceVersion Версия фигуры у клиента.
     * @param bool $isHidden Скрыть ли.
     *
     * @return void
     */
    public function __construct(
        public readonly int $pieceId,
        public readonly int $expectedPieceVersion,
        public readonly bool $isHidden,
    ) {
    }
}
