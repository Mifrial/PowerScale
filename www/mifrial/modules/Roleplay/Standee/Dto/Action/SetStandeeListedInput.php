<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `standee.setListed`.
 */
final class SetStandeeListedInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Набор.
     * @param bool $listed Показывать в выборе.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly bool $listed,
    ) {
    }
}
