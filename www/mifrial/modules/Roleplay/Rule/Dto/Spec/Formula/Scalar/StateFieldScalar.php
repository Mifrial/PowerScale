<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Поле строки состояния: `value` или `parameters.<code>`.
 */
final class StateFieldScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param string|null $stateCode Чужой код или null — текущая строка.
     * @param string $field Поле.
     *
     * @return void
     */
    public function __construct(
        private readonly ?string $stateCode,
        private readonly string $field,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'state_field';
    }

    /**
     * Код состояния.
     *
     * @return string|null Значение.
     */
    public function getStateCode(): ?string
    {
        return $this->stateCode;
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
