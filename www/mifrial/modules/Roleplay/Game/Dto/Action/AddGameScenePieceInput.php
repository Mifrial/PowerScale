<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.sceneAddPiece.
 */
final class AddGameScenePieceInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $pieceKind Вид фигуры.
     * @param int|null $npcId NPC для `npc`.
     * @param string|null $label Подпись.
     *
     * @return void
     */
    public function __construct(
        public readonly int $sceneId,
        public readonly int $expectedStateVersion,
        public readonly string $pieceKind,
        public readonly ?int $npcId = null,
        public readonly ?string $label = null,
    ) {
    }
}
