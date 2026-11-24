<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Произведение скалярных формул.
 */
final class MultiplyScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param array<int, ScalarFormula> $items Множители.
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
        return 'multiply';
    }

    /**
     * Множители.
     *
     * @return array<int, ScalarFormula> Значение.
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
