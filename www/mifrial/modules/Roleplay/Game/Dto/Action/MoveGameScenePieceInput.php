<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneMovePiece.
 */
final class MoveGameScenePieceInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $pieceId Фигура.
     * @param int $expectedPieceVersion Версия фигуры у клиента.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int|null $facing Поворот или null — сохранить прежний.
     * @param int|null $surfaceLevel Уровень поверхности или null — сохранить прежний.
     * @param bool $override Намеренный перенос ведущего вне правил.
     * @param string|null $comment Комментарий ведущего к переносу.
     *
     * @return void
     */
    public function __construct(
        public readonly int $pieceId,
        public readonly int $expectedPieceVersion,
        public readonly int $boardId,
        public readonly int $x,
        public readonly int $y,
        public readonly ?int $facing = null,
        public readonly ?int $surfaceLevel = null,
        public readonly bool $override = false,
        public readonly ?string $comment = null,
    ) {
    }
}
