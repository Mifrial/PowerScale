<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Целое частное вниз.
 */
final class FloorDivScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param ScalarFormula $dividend Делимое.
     * @param ScalarFormula $divisor Делитель.
     *
     * @return void
     */
    public function __construct(
        private readonly ScalarFormula $dividend,
        private readonly ScalarFormula $divisor,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'floor_div';
    }

    /**
     * Делимое.
     *
     * @return ScalarFormula Значение.
     */
    public function getDividend(): ScalarFormula
    {
        return $this->dividend;
    }

    /**
     * Делитель.
     *
     * @return ScalarFormula Значение.
     */
    public function getDivisor(): ScalarFormula
    {
        return $this->divisor;
    }
}
