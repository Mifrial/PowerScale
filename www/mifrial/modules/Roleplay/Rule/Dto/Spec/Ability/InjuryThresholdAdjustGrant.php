<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Сдвиг порога последствий увечья: на сколько граней труднее получить флаг.
 */
final class InjuryThresholdAdjustGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param string $threshold Имя порога из `maim_thresholds`.
     * @param int $amount Сдвиг.
     * @param bool $permanent Постоянный грант.
     *
     * @return void
     */
    public function __construct(
        private readonly string $threshold,
        private readonly int $amount,
        private readonly bool $permanent,
    ) {
    }

    /**
     * Тип гранта.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'injury_threshold_adjust';
    }

    /**
     * Имя порога.
     *
     * @return string Значение.
     */
    public function getThreshold(): string
    {
        return $this->threshold;
    }

    /**
     * Сдвиг порога.
     *
     * @return int Значение.
     */
    public function getAmount(): int
    {
        return $this->amount;
    }

    /**
     * Постоянный грант.
     *
     * @return bool Значение.
     */
    public function isPermanent(): bool
    {
        return $this->permanent;
    }
}
