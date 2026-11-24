<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModify;

/**
 * Грант state_modify: общий value-object с эффектом состояния.
 */
final class StateModifyGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param StateModify $modify Модификатор.
     * @param bool $permanent Действует на уровнях ниже своего блока.
     *
     * @return void
     */
    public function __construct(
        private readonly StateModify $modify,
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
