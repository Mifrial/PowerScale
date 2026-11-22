<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;

/**
 * Вход `bestiary.createPackVariation`.
 */
final class CreateBestiaryPackVariationInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $packId Пак.
     * @param OptionalInt $sourceVariationId Вариация-источник.
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return void
     */
    public function __construct(
        public readonly int $packId,
        public readonly OptionalInt $sourceVariationId,
        public readonly int $spaceId,
        public readonly int $revision,
    ) {
    }
}
