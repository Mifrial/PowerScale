<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalString;

/**
 * Вход `bestiary.movePackCreature`.
 */
final class MoveBestiaryPackCreatureInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $variationId Вариация.
     * @param int $creatureId Существо.
     * @param OptionalString $sectionCode Новый раздел (null — корень).
     *
     * @return void
     */
    public function __construct(
        public readonly int $variationId,
        public readonly int $creatureId,
        public readonly OptionalString $sectionCode,
    ) {
    }
}
