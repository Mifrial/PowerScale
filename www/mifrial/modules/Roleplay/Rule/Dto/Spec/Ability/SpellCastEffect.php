<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Один эффект улучшения каста или магического инструмента.
 */
final class SpellCastEffect
{
    /**
     * Создаёт эффект. Поля, не относящиеся к типу, остаются значениями по умолчанию.
     *
     * @param string $type Тип эффекта.
     * @param int $value Величина эффекта.
     * @param bool $perStep Величина умножается на выбранные шаги.
     * @param string|null $source Источник преимущества.
     * @param int $powerPerStep Требуемая мощь за шаг дальности.
     * @param int $controlBase Требуемый контроль дальности.
     * @param string $resourceKind Вид ресурса заёма.
     * @param int $powerPerSpend Мощь за один заём.
     * @param int $controlPerSpend Контроль за один заём.
     * @param SpellChain|null $chain Цепь прыжков.
     * @param SpellChargeCap|null $chargeCap Потолок зарядов.
     *
     * @return void
     */
    public function __construct(
        private readonly string $type,
        private readonly int $value = 0,
        private readonly bool $perStep = false,
        private readonly ?string $source = null,
        private readonly int $powerPerStep = 0,
        private readonly int $controlBase = 0,
        private readonly string $resourceKind = '',
        private readonly int $powerPerSpend = 0,
        private readonly int $controlPerSpend = 0,
        private readonly ?SpellChain $chain = null,
        private readonly ?SpellChargeCap $chargeCap = null,
    ) {
    }

    /**
     * Тип эффекта.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Величина.
     *
     * @return int Число.
     */
    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Величина пошаговая.
     *
     * @return bool true, если умножается на шаги.
     */
    public function isPerStep(): bool
    {
        return $this->perStep;
    }

    /**
     * Источник преимущества.
     *
     * @return string|null Код или null.
     */
    public function getSource(): ?string
    {
        return $this->source;
    }

    /**
     * Требуемая мощь за шаг дальности.
     *
     * @return int Число.
     */
    public function getPowerPerStep(): int
    {
        return $this->powerPerStep;
    }

    /**
     * Требуемый контроль дальности.
     *
     * @return int Число.
     */
    public function getControlBase(): int
    {
        return $this->controlBase;
    }

    /**
     * Вид ресурса заёма.
     *
     * @return string Код.
     */
    public function getResourceKind(): string
    {
        return $this->resourceKind;
    }

    /**
     * Мощь за один заём.
     *
     * @return int Число.
     */
    public function getPowerPerSpend(): int
    {
        return $this->powerPerSpend;
    }

    /**
     * Контроль за один заём.
     *
     * @return int Число.
     */
    public function getControlPerSpend(): int
    {
        return $this->controlPerSpend;
    }

    /**
     * Цепь прыжков.
     *
     * @return SpellChain|null Цепь или null.
     */
    public function getChain(): ?SpellChain
    {
        return $this->chain;
    }

    /**
     * Потолок зарядов.
     *
     * @return SpellChargeCap|null Потолок или null.
     */
    public function getChargeCap(): ?SpellChargeCap
    {
        return $this->chargeCap;
    }

    /**
     * Состояние остаётся после срока.
     *
     * @return bool true, если тип state_permanence.
     */
    public function isStatePermanence(): bool
    {
        return $this->type === 'state_permanence';
    }
}
