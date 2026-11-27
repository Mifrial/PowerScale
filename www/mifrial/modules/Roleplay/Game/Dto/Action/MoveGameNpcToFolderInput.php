<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.moveNpcToFolder: перенос NPC в папку с CAS.
 */
final class MoveGameNpcToFolderInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     * @param string $folderCode Код папки или '' для корня.
     * @param int $expectedNpcActualVersion Ожидаемый CAS NPC.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $npcId,
        public readonly string $folderCode,
        public readonly int $expectedNpcActualVersion,
    ) {
    }
}
