<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход создания набора карт.
 */
final class CreateCardSetInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Система правил.
     * @param string $name Название.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $name,
    ) {
    }
}
