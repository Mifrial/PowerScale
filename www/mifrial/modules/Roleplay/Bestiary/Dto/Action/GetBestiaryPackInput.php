<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.getPack`.
 */
final class GetBestiaryPackInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Пак.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
    ) {
    }
}
