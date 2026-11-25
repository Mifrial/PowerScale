<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StatePeriodicity;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Spec яда.
 */
final class PoisonSpec implements RuleSpec
{
    /**
     * Создаёт значение.
     *
     * @param ?string $iconCode Иконка.
     * @param string $damageTypeCode Тип урона.
     * @param ?DimensionalNumber $defaultStrength Сила по умолчанию.
     * @param StatePeriodicity|null $defaultPeriodicity Периодичность по умолчанию.
     * @param StateDecay|null $defaultDecay Затухание по умолчанию.
     * @param ?string $targetStateCode Состояние отравления.
     * @param int $defaultDelay Задержка до первого тика в ходах.
     *
     * @return void
     */
    public function __construct(
        private readonly ?string $iconCode,
        private readonly string $damageTypeCode,
        private readonly ?DimensionalNumber $defaultStrength,
        private readonly ?StatePeriodicity $defaultPeriodicity = null,
        private readonly ?StateDecay $defaultDecay = null,
        private readonly ?string $targetStateCode = null,
        private readonly int $defaultDelay = 0,
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'poison';
    }

    /**
     * Иконка.
     *
     * @return ?string Значение.
     */
    public function getIconCode(): ?string
    {
        return $this->iconCode;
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
     * Сила по умолчанию.
     *
     * @return ?DimensionalNumber Значение.
     */
    public function getDefaultStrength(): ?DimensionalNumber
    {
        return $this->defaultStrength;
    }

    /**
     * Периодичность по умолчанию.
     *
     * @return StatePeriodicity|null Значение.
     */
    public function getDefaultPeriodicity(): ?StatePeriodicity
    {
        return $this->defaultPeriodicity;
    }

    /**
     * Затухание по умолчанию.
     *
     * @return StateDecay|null Значение.
     */
    public function getDefaultDecay(): ?StateDecay
    {
        return $this->defaultDecay;
    }

    /**
     * Состояние, в которое превращается яд.
     *
     * @return ?string Код состояния.
     */
    public function getTargetStateCode(): ?string
    {
        return $this->targetStateCode;
    }

    /**
     * Задержка до первого тика.
     *
     * @return int Ходы.
     */
    public function getDefaultDelay(): int
    {
        return $this->defaultDelay;
    }
}
