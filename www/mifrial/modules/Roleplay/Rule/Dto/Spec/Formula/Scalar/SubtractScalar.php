<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Левая свёртка вычитания: первый минус остальные.
 */
final class SubtractScalar implements ScalarFormula
{
    /**
     * Создаёт узел.
     *
     * @param array<int, ScalarFormula> $items Уменьшаемое и вычитаемые.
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
        return 'subtract';
    }

    /**
     * Слагаемые.
     *
     * @return array<int, ScalarFormula> Значение.
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
