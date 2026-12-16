<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичного чтения определения карты.
 */
final class GetCardDefinitionInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $id Идентификатор определения.
     *
     * @return void
     */
    public function __construct(
        public readonly int $id,
    ) {
    }
}
