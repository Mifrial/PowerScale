<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula;

/**
 * Наименьшая из размерных формул.
 */
final class MinDimensionalNode implements DimensionalFormula
{
    /**
     * Создаёт узел.
     *
     * @param array<int, DimensionalFormula> $items Кандидаты.
     *
     * @return void
     */
    public function __construct(
        private readonly array $items,
    ) {
    }

    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'min';
    }

    /**
     * Кандидаты.
     *
     * @return array<int, DimensionalFormula> Значение.
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
