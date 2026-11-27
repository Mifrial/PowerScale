<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar;

/**
 * Текущая мана оцениваемого предмета.
 */
final class ItemManaScalar implements ScalarFormula
{
    /**
     * Тип узла.
     *
     * @return string Код.
     */
    public function getNode(): string
    {
        return 'item_mana';
    }
}
