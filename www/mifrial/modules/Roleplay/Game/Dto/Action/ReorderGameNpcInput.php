<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.reorderNpc: новый порядок НПС внутри папки.
 */
final class ReorderGameNpcInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param int $npcId Перемещаемый NPC.
     * @param string $folderCode Папка или '' для корня.
     * @param int|null $targetNpcId Строка, рядом с которой вставляем; null — в конец.
     * @param string $placement Значение before или after.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly int $npcId,
        public readonly string $folderCode,
        public readonly ?int $targetNpcId,
        public readonly string $placement,
    ) {
    }
}
