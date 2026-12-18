<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход действия cardTable.
 */
final class CreateCardTableInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param mixed $seats Сырой список стульев.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return void
     */
    public function __construct(
        public readonly string $ruleset,
        public readonly string $mode,
        public readonly string $name,
        public readonly mixed $seats,
        public readonly bool $hotSeat = false,
    ) {
    }
}
