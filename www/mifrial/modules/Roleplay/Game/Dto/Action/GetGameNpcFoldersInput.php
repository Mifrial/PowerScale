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
     * @param string $query Подстрока по имени и тегам для счётчиков.
     * @param array<mixed> $tags Точные теги (AND) для счётчиков.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly bool $withCounts = false,
        public readonly string $query = '',
        public readonly array $tags = [],
    ) {
    }
}
