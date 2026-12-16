<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход мягкого выключения набора карт.
 */
final class DeactivateCardSetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $setId Идентификатор набора.
     *
     * @return void
     */
    public function __construct(
        public readonly int $setId,
    ) {
    }
}
