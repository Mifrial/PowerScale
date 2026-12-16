<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход публичного чтения набора карт.
 */
final class GetCardSetInput implements IActionInput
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
