<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Слой защиты от состояния.
 */
final class DefenseEffect implements StateEffect
{
    /**
     * Создаёт ветку.
     *
     * @param DimensionalNumber $value Величина.
     * @param int|null $durability Надёжность; null — слой не изнашивается.
     * @param string $sourceCode Источник.
     * @param bool $protectsInternal Держит внутренний урон.
     * @param bool $perUnit На единицу.
     *
     * @return void
     */
    public function __construct(
        private readonly DimensionalNumber $value,
        private readonly ?int $durability,
        private readonly string $sourceCode,
        private readonly bool $protectsInternal,
        private readonly bool $perUnit,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'defense';
    }

    /**
     * Величина.
     *
     * @return DimensionalNumber Значение.
     */
    public function getValue(): DimensionalNumber
    {
        return $this->value;
    }

    /**
     * Надёжность. null — слой не изнашивается.
     *
     * @return int|null Значение.
     */
    public function getDurability(): ?int
    {
        return $this->durability;
    }

    /**
     * Источник.
     *
     * @return string Значение.
     */
    public function getSourceCode(): string
    {
        return $this->sourceCode;
    }

    /**
     * Держит внутренний урон.
     *
     * @return bool Значение.
     */
    public function isProtectsInternal(): bool
    {
        return $this->protectsInternal;
    }

    /**
     * На единицу.
     *
     * @return bool Значение.
     */
    public function isPerUnit(): bool
    {
        return $this->perUnit;
    }
}
