<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход мягкого выключения колоды.
 */
final class DeactivateCardDeckInput implements IActionInput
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
