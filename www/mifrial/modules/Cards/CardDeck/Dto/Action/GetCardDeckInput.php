<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичного чтения колоды.
 */
final class GetCardDeckInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор колоды.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
    ) {
    }
}
