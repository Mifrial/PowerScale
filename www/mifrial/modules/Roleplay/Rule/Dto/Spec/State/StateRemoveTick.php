<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Тик: снять с целевого состояния, не ниже нуля.
 */
final class StateRemoveTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $targetStateCode Цель.
     * @param ScalarFormula $amount Снятие.
     * @param bool $perUnit Умножить на значение строки источника.
     *
     * @return void
     */
    public function __construct(
        private readonly string $targetStateCode,
        private readonly ScalarFormula $amount,
        private readonly bool $perUnit,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_remove';
    }

    /**
     * Цель.
     *
     * @return string Значение.
     */
    public function getTargetStateCode(): string
    {
        return $this->targetStateCode;
    }

    /**
     * Снятие.
     *
     * @return ScalarFormula Значение.
     */
    public function getAmount(): ScalarFormula
    {
        return $this->amount;
    }

    /**
     * Умножить на значение источника.
     *
     * @return bool Значение.
     */
    public function isPerUnit(): bool
    {
        return $this->perUnit;
    }
}
