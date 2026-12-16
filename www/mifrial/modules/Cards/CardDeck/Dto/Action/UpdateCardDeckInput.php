<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход переименования колоды.
 */
final class UpdateCardDeckInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор колоды.
     * @param string $name Новое название.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
    ) {
    }
}
