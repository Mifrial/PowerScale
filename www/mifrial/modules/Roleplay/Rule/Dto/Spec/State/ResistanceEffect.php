<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Сопротивление урону от состояния.
 */
final class ResistanceEffect implements StateEffect
{
    /**
     * Создаёт ветку.
     *
     * @param string $damageTypeCode Тип урона.
     * @param DimensionalNumber $value Величина.
     * @param string $sourceCode Источник.
     * @param bool $protectsInternal Держит внутренний урон.
     * @param bool $perUnit На единицу.
     *
     * @return void
     */
    public function __construct(
        private readonly string $damageTypeCode,
        private readonly DimensionalNumber $value,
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
        return 'resistance';
    }

    /**
     * Тип урона.
     *
     * @return string Значение.
     */
    public function getDamageTypeCode(): string
    {
        return $this->damageTypeCode;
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
