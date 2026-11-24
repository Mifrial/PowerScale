<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Condition;

/**
 * Параметр задан и не null.
 */
final class IsSetCondition implements ScalarCondition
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
        return 'is_set';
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
