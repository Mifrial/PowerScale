<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход правки набора карт.
 */
final class UpdateCardSetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $setId Идентификатор набора.
     * @param string $name Новое название.
     *
     * @return void
     */
    public function __construct(
        public readonly int $setId,
        public readonly string $name,
    ) {
    }
}
