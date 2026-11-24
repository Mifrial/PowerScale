<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Пассивный эффект состояния state_modify.
 */
final class StateModifyEffect implements StateEffect
{
    /**
     * Создаёт эффект.
     *
     * @param StateModify $modify Модификатор.
     *
     * @return void
     */
    public function __construct(private readonly StateModify $modify)
    {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_modify';
    }

    /**
     * Модификатор.
     *
     * @return StateModify Значение.
     */
    public function getModify(): StateModify
    {
        return $this->modify;
    }
}
