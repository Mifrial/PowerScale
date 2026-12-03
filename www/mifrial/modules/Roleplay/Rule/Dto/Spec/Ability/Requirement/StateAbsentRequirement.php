<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability\Requirement;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityRequirement;

/**
 * Состояние не должно быть активно.
 */
final class StateAbsentRequirement implements AbilityRequirement
{
    /**
     * Создаёт требование.
     *
     * @param string $stateCode Состояние.
     *
     * @return void
     */
    public function __construct(private readonly string $stateCode)
    {
    }

    /**
     * Вид.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'state_absent';
    }

    /**
     * Состояние.
     *
     * @return string Код.
     */
    public function getStateCode(): string
    {
        return $this->stateCode;
    }
}
