<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Тик: периодический урон строки состояния.
 */
final class DamageOverTimeTick implements StateTickEffect
{
    /**
     * Создаёт тик.
     *
     * @param string $damageKind Value, fixed или parameter.
     * @param string|null $parameter Параметр при damage.kind parameter.
     * @param int $amount Число при damage.kind fixed.
     * @param string|null $damageTypeCode Тип урона из поля тика.
     * @param StatePeriodicity|null $periodicity Периодичность из поля тика.
     * @param StateDecay|null $decay Затухание из поля тика.
     *
     * @return void
     */
    public function __construct(
        private readonly string $damageKind,
        private readonly ?string $parameter,
        private readonly int $amount,
        private readonly ?string $damageTypeCode,
        private readonly ?StatePeriodicity $periodicity,
        private readonly ?StateDecay $decay,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'damage_over_time';
    }

    /**
     * Вид урона.
     *
     * @return string Значение.
     */
    public function getDamageKind(): string
    {
        return $this->damageKind;
    }

    /**
     * Параметр урона.
     *
     * @return string|null Значение.
     */
    public function getParameter(): ?string
    {
        return $this->parameter;
    }

    /**
     * Фиксированный урон.
     *
     * @return int Значение.
     */
    public function getAmount(): int
    {
        return $this->amount;
    }

    /**
     * Тип урона из поля тика.
     *
     * @return string|null Значение.
     */
    public function getDamageTypeCode(): ?string
    {
        return $this->damageTypeCode;
    }

    /**
     * Периодичность из поля тика.
     *
     * @return StatePeriodicity|null Значение.
     */
    public function getPeriodicity(): ?StatePeriodicity
    {
        return $this->periodicity;
    }

    /**
     * Затухание из поля тика.
     *
     * @return StateDecay|null Значение.
     */
    public function getDecay(): ?StateDecay
    {
        return $this->decay;
    }
}
