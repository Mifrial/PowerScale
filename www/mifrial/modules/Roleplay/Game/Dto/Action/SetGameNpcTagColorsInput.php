<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход game.setNpcTagColors: пакетная смена цветов тегов игры.
 */
final class SetGameNpcTagColorsInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $gameId Игра.
     * @param array<mixed> $colors Список `{code: string, color: string}`.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameId,
        public readonly array $colors = [],
    ) {
    }
}
