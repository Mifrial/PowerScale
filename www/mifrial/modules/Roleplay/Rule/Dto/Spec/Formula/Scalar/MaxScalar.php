<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Максимум скалярных формул.
 */
final class MaxScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param array<int, ScalarFormula> $items Значения.
     *
     * @return void
     */
    public function __construct(private readonly array $items)
    {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'max';
    }

    /**
     * Значения.
     *
     * @return array<int, ScalarFormula> Значение.
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
