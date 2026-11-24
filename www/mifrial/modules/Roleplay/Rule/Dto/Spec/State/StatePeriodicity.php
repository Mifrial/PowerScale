<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Периодичность периодического урона.
 */
final class StatePeriodicity
{
    /**
     * Создаёт периодичность.
     *
     * @param int $value Период в шагах.
     * @param string $step Шаг, для тика только turn.
     *
     * @return void
     */
    public function __construct(
        private readonly int $value,
        private readonly string $step,
    ) {
    }

    /**
     * Вид.
     *
     * @return string Код.
     */
    public function getKind(): string
    {
        return 'literal';
    }

    /**
     * Период.
     *
     * @return int Значение.
     */
    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Шаг.
     *
     * @return string Значение.
     */
    public function getStep(): string
    {
        return $this->step;
    }
}
