<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход мягкого выключения определения карты.
 */
final class DeactivateCardDefinitionInput implements IActionInput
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
