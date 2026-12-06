<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Шаги улучшения каста.
 */
final class SpellUpgradeSteps
{
    /**
     * Создаёт шаги.
     *
     * @param int|null $max Предел выбранного значения или null.
     * @param int $requiredPowerPerStep Требуемая мощь за шаг.
     *
     * @return void
     */
    public function __construct(
        private readonly ?int $max = null,
        private readonly int $requiredPowerPerStep = 0,
    ) {
    }

    /**
     * Предел шагов.
     *
     * @return int|null Число или null.
     */
    public function getMax(): ?int
    {
        return $this->max;
    }

    /**
     * Требуемая мощь за шаг.
     *
     * @return int Число.
     */
    public function getRequiredPowerPerStep(): int
    {
        return $this->requiredPowerPerStep;
    }
}
