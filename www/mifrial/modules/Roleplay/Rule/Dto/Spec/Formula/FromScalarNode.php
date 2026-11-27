<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Скалярная формула как пара «значение | 0».
 */
final class FromScalarNode implements DimensionalFormula
{
    /**
     * Создаёт узел.
     *
     * @param ScalarFormula $value Скаляр.
     *
     * @return void
     */
    public function __construct(
        private readonly ScalarFormula $value,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'from_scalar';
    }

    /**
     * Скаляр.
     *
     * @return ScalarFormula Значение.
     */
    public function getValue(): ScalarFormula
    {
        return $this->value;
    }
}
