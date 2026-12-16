<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход полной замены состава колоды.
 */
final class UpdateCardDeckEntriesInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор колоды.
     * @param mixed $entries JSON-список записей состава.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
        public readonly mixed $entries,
    ) {
    }
}
