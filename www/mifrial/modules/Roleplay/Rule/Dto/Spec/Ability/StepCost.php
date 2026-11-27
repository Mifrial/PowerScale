<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Component\TurnAmount;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Цена шага процесса.
 */
final class StepCost
{
    /**
     * Создаёт цену.
     *
     * @param string $resourceCode Ресурс.
     * @param int|DimensionalNumber|TurnAmount $amount Количество.
     *
     * @return void
     */
    public function __construct(
        private readonly string $resourceCode,
        private readonly int|DimensionalNumber|TurnAmount $amount,
    ) {
    }

    /**
     * Ресурс.
     *
     * @return string Код.
     */
    public function getResourceCode(): string
    {
        return $this->resourceCode;
    }

    /**
     * Количество.
     *
     * @return int|DimensionalNumber|TurnAmount Значение.
     */
    public function getAmount(): int|DimensionalNumber|TurnAmount
    {
        return $this->amount;
    }
}
