<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Левое значение не меньше правого.
 */
final class GteCondition implements ScalarCondition
{
    /**
     * Создаёт условие.
     *
     * @param ScalarFormula $left Левое.
     * @param ScalarFormula $right Правое.
     *
     * @return void
     */
    public function __construct(
        private readonly ScalarFormula $left,
        private readonly ScalarFormula $right,
    ) {
    }

    /**
     * Тип условия.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'gte';
    }

    /**
     * Левое значение.
     *
     * @return ScalarFormula Значение.
     */
    public function getLeft(): ScalarFormula
    {
        return $this->left;
    }

    /**
     * Правое значение.
     *
     * @return ScalarFormula Значение.
     */
    public function getRight(): ScalarFormula
    {
        return $this->right;
    }
}
