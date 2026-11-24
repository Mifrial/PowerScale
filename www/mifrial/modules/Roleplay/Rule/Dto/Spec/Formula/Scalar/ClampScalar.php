<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Ограничение значения границами.
 */
final class ClampScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param ScalarFormula $value Значение.
     * @param ScalarFormula|null $min Нижняя граница или null.
     * @param ScalarFormula|null $max Верхняя граница или null.
     *
     * @return void
     */
    public function __construct(
        private readonly ScalarFormula $value,
        private readonly ?ScalarFormula $min,
        private readonly ?ScalarFormula $max,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'clamp';
    }

    /**
     * Значение.
     *
     * @return ScalarFormula Значение.
     */
    public function getValue(): ScalarFormula
    {
        return $this->value;
    }

    /**
     * Нижняя граница.
     *
     * @return ScalarFormula|null Значение.
     */
    public function getMin(): ?ScalarFormula
    {
        return $this->min;
    }

    /**
     * Верхняя граница.
     *
     * @return ScalarFormula|null Значение.
     */
    public function getMax(): ?ScalarFormula
    {
        return $this->max;
    }
}
