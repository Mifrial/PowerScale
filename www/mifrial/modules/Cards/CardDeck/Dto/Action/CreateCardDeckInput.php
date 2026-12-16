<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход создания колоды.
 */
final class CreateCardDeckInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $mode,
        public readonly string $name,
    ) {
    }
}
