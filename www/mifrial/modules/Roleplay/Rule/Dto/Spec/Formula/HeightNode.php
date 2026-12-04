<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula;

/**
 * Рост актора из контекста формулы.
 */
final class HeightNode implements DimensionalFormula
{
    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'height';
    }
}
