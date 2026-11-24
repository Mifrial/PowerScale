<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition\ScalarCondition;

/**
 * Ветвление по условию.
 */
final class IfScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param ScalarCondition $condition Условие.
     * @param ScalarFormula $then Ветка истины.
     * @param ScalarFormula $else Ветка лжи.
     *
     * @return void
     */
    public function __construct(
        private readonly ScalarCondition $condition,
        private readonly ScalarFormula $then,
        private readonly ScalarFormula $else,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'if';
    }

    /**
     * Условие.
     *
     * @return ScalarCondition Значение.
     */
    public function getCondition(): ScalarCondition
    {
        return $this->condition;
    }

    /**
     * Ветка истины.
     *
     * @return ScalarFormula Значение.
     */
    public function getThen(): ScalarFormula
    {
        return $this->then;
    }

    /**
     * Ветка лжи.
     *
     * @return ScalarFormula Значение.
     */
    public function getElse(): ScalarFormula
    {
        return $this->else;
    }
}
