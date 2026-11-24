<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition;

/**
 * Есть stored/runtime-строка кода.
 *
 * Узел допустим только как условие `if`, не как число.
 */
final class StatePresentCondition implements ScalarCondition
{
    /**
     * Создаёт условие.
     *
     * @param string $stateCode Код состояния.
     *
     * @return void
     */
    public function __construct(private readonly string $stateCode)
    {
    }

    /**
     * Тип условия.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_present';
    }

    /**
     * Код состояния.
     *
     * @return string Значение.
     */
    public function getStateCode(): string
    {
        return $this->stateCode;
    }
}
