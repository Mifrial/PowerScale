<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.setPackActive`.
 */
final class SetBestiaryPackActiveInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Пак.
     * @param bool $active Активность.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly bool $active,
    ) {
    }
}
