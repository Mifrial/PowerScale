<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Dto\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionInput;

/**
 * Вход `bestiary.setPackActiveVariation`.
 */
final class SetBestiaryPackVariationActiveInput implements IActionInput
{
    /**
     * Собирает вход.
     *
     * @param int $variationId Вариация.
     * @param bool $active Активность.
     *
     * @return void
     */
    public function __construct(
        public readonly int $variationId,
        public readonly bool $active,
    ) {
    }
}
