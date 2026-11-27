<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.saveNpcFolders: полная замена дерева папок игры.
 */
final class SaveGameNpcFoldersInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param array<mixed> $folders Узлы `{code, name, description, parentCode, sortOrder, icon}`.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly array $folders = [],
    ) {
    }
}
