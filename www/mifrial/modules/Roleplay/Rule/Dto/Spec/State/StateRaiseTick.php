<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Тик: поднять целевое состояние до floor((источник − offset) / every).
 */
final class StateRaiseTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $targetStateCode Цель.
     * @param int $every Делитель.
     * @param int $offset Сдвиг источника.
     *
     * @return void
     */
    public function __construct(
        private readonly string $targetStateCode,
        private readonly int $every,
        private readonly int $offset,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_raise';
    }

    /**
     * Цель.
     *
     * @return string Значение.
     */
    public function getTargetStateCode(): string
    {
        return $this->targetStateCode;
    }

    /**
     * Делитель.
     *
     * @return int Значение.
     */
    public function getEvery(): int
    {
        return $this->every;
    }

    /**
     * Сдвиг.
     *
     * @return int Значение.
     */
    public function getOffset(): int
    {
        return $this->offset;
    }
}
