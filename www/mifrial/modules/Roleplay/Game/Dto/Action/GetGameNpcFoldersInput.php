<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.getNpcFolders: дерево папок игры.
 */
final class GetGameNpcFoldersInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param bool $withCounts Запросить счётчики НПС по папкам.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly bool $withCounts = false,
    ) {
    }
}
