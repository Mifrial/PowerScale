<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Поле цели `state_modify`.
 */
final class TargetFieldScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param string $field Поле.
     *
     * @return void
     */
    public function __construct(private readonly string $field)
    {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'target_field';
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
}
