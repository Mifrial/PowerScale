<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition;

/**
 * Bool-параметр истинен.
 */
final class IsTrueCondition implements ScalarCondition
{
    /**
     * Создаёт условие.
     *
     * @param string $field Поле `parameters.<code>`.
     *
     * @return void
     */
    public function __construct(private readonly string $field)
    {
    }

    /**
     * Тип условия.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'is_true';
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
