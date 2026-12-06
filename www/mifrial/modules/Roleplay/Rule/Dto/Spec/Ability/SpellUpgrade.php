<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Пакет улучшения каста: активация, эффекты, область и шаги.
 */
final class SpellUpgrade
{
    /**
     * Создаёт пакет.
     *
     * @param string $activation Cast или passive.
     * @param array<int, SpellCastEffect> $effects Эффекты.
     * @param SpellUpgradeScope|null $scope Область применимости.
     * @param SpellUpgradeSteps|null $steps Шаги.
     *
     * @return void
     */
    public function __construct(
        private readonly string $activation,
        private readonly array $effects,
        private readonly ?SpellUpgradeScope $scope = null,
        private readonly ?SpellUpgradeSteps $steps = null,
    ) {
    }

    /**
     * Активация.
     *
     * @return string cast или passive.
     */
    public function getActivation(): string
    {
        return $this->activation;
    }

    /**
     * Эффекты.
     *
     * @return array<int, SpellCastEffect> Список.
     */
    public function getEffects(): array
    {
        return $this->effects;
    }

    /**
     * Область применимости.
     *
     * @return SpellUpgradeScope|null Область или null.
     */
    public function getScope(): ?SpellUpgradeScope
    {
        return $this->scope;
    }

    /**
     * Шаги.
     *
     * @return SpellUpgradeSteps|null Шаги или null.
     */
    public function getSteps(): ?SpellUpgradeSteps
    {
        return $this->steps;
    }

    /**
     * Пакет пассивный и не выбирается в касте.
     *
     * @return bool true, если activation = passive.
     */
    public function isPassive(): bool
    {
        return $this->activation === 'passive';
    }
}
