<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Тик: проверка при пороге и запись результата в целевое состояние.
 */
final class StateCheckTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $checkCode Код проверки.
     * @param string $targetStateCode Цель.
     * @param int $atLeast Порог.
     * @param int $step Шаг деления.
     * @param StateCheckDifficulty $difficulty Сложность.
     * @param string $write Rating, success или failure.
     * @param string $when Increased или always.
     *
     * @return void
     */
    public function __construct(
        private readonly string $checkCode,
        private readonly string $targetStateCode,
        private readonly int $atLeast,
        private readonly int $step,
        private readonly StateCheckDifficulty $difficulty,
        private readonly string $write,
        private readonly string $when,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_check';
    }

    /**
     * Проверка.
     *
     * @return string Значение.
     */
    public function getCheckCode(): string
    {
        return $this->checkCode;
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
     * Порог.
     *
     * @return int Значение.
     */
    public function getAtLeast(): int
    {
        return $this->atLeast;
    }

    /**
     * Шаг.
     *
     * @return int Значение.
     */
    public function getStep(): int
    {
        return $this->step;
    }

    /**
     * Сложность.
     *
     * @return StateCheckDifficulty Значение.
     */
    public function getDifficulty(): StateCheckDifficulty
    {
        return $this->difficulty;
    }

    /**
     * Что писать.
     *
     * @return string Значение.
     */
    public function getWrite(): string
    {
        return $this->write;
    }

    /**
     * Когда выполнять.
     *
     * @return string Значение.
     */
    public function getWhen(): string
    {
        return $this->when;
    }
}
