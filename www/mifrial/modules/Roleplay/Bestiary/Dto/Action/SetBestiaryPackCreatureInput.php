<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.setPackCreature`.
 */
final class SetBestiaryPackCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param OptionalString $sectionCode Раздел.
     * @param int $sortOrder Порядок.
     *
     * @return void
     */
    public function __construct(
        public readonly int $variationId,
        public readonly int $creatureId,
        public readonly OptionalString $sectionCode,
        public readonly int $sortOrder,
    ) {
    }
}
