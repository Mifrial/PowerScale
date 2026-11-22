<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.removePackCreature`.
 */
final class RemoveBestiaryPackCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     *
     * @return void
     */
    public function __construct(
        public readonly int $variationId,
        public readonly int $creatureId,
    ) {
    }
}
