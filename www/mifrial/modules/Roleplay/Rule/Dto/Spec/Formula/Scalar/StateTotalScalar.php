<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Итог числового состояния.
 */
final class StateTotalScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param string $stateCode Код состояния.
     *
     * @return void
     */
    public function __construct(private readonly string $stateCode)
    {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'state_total';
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
