<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Пассивный модификатор состояния: общая форма эффекта и гранта.
 */
final class StateModify
{
    /**
     * Создаёт модификатор.
     *
     * @param string $targetStateCode Целевое состояние.
     * @param string $target Period, value, damage или decay.
     * @param string $operation Multiply, divide, add, subtract или set.
     * @param ScalarFormula|null $value Формула; null только для decay.set.
     * @param bool $perUnit Умножить на сырое значение источника/уровень гранта.
     * @param string|null $sourceCode Метка источника.
     * @param StateDecay|null $decay Новое затухание для target decay и operation set.
     *
     * @return void
     */
    public function __construct(
        private readonly string $targetStateCode,
        private readonly string $target,
        private readonly string $operation,
        private readonly ?ScalarFormula $value,
        private readonly bool $perUnit,
        private readonly ?string $sourceCode,
        private readonly ?StateDecay $decay,
    ) {
    }

    /**
     * Целевое состояние.
     *
     * @return string Значение.
     */
    public function getTargetStateCode(): string
    {
        return $this->targetStateCode;
    }

    /**
     * Цель.
     *
     * @return string Значение.
     */
    public function getTarget(): string
    {
        return $this->target;
    }

    /**
     * Операция.
     *
     * @return string Значение.
     */
    public function getOperation(): string
    {
        return $this->operation;
    }

    /**
     * Формула.
     *
     * @return ScalarFormula|null Значение.
     */
    public function getValue(): ?ScalarFormula
    {
        return $this->value;
    }

    /**
     * На единицу.
     *
     * @return bool Значение.
     */
    public function isPerUnit(): bool
    {
        return $this->perUnit;
    }

    /**
     * Метка источника.
     *
     * @return string|null Значение.
     */
    public function getSourceCode(): ?string
    {
        return $this->sourceCode;
    }

    /**
     * Новое затухание.
     *
     * @return StateDecay|null Значение.
     */
    public function getDecay(): ?StateDecay
    {
        return $this->decay;
    }
}
