<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalFormula;

/**
 * Ветка defense_slot: добавляет слой защиты с вычисляемым значением.
 */
final class DefenseSlotOp implements ItemModifierOp
{
    /**
     * Создаёт ветку.
     *
     * @param DimensionalFormula $value Защита слоя.
     * @param int|null $durability Надёжность.
     * @param bool $protectsInternal Держит ли внутренний урон.
     *
     * @return void
     */
    public function __construct(
        private readonly DimensionalFormula $value,
        private readonly ?int $durability,
        private readonly bool $protectsInternal,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'defense_slot';
    }

    /**
     * Защита слоя.
     *
     * @return DimensionalFormula Формула.
     */
    public function getValue(): DimensionalFormula
    {
        return $this->value;
    }

    /**
     * Надёжность.
     *
     * @return int|null Число или null.
     */
    public function getDurability(): ?int
    {
        return $this->durability;
    }

    /**
     * Держит ли слой внутренний урон.
     *
     * @return bool Значение.
     */
    public function isProtectsInternal(): bool
    {
        return $this->protectsInternal;
    }
}
