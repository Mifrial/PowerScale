<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Тик: шаг значения или длительности строки.
 */
final class StateValueStepTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $field Value или duration.
     * @param ScalarFormula $amount Шаг.
     * @param bool $removeAtZero Снять строку при сыром результате <= 0 (только value).
     *
     * @return void
     */
    public function __construct(
        private readonly string $field,
        private readonly ScalarFormula $amount,
        private readonly bool $removeAtZero,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_value_step';
    }

    /**
     * Поле.
     *
     * @return string Значение.
     */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * Шаг.
     *
     * @return ScalarFormula Значение.
     */
    public function getAmount(): ScalarFormula
    {
        return $this->amount;
    }

    /**
     * Снимать при нуле.
     *
     * @return bool Значение.
     */
    public function isRemoveAtZero(): bool
    {
        return $this->removeAtZero;
    }
}
