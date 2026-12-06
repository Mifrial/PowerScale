<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;

/**
 * Операция модификатора: эффект магического инструмента.
 */
final class SpellEffectOp implements ItemModifierOp
{
    /**
     * Создаёт операцию.
     *
     * @param SpellCastEffect $effect Эффект.
     *
     * @return void
     */
    public function __construct(private readonly SpellCastEffect $effect)
    {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'spell_effect';
    }

    /**
     * Эффект инструмента.
     *
     * @return SpellCastEffect Эффект.
     */
    public function getEffect(): SpellCastEffect
    {
        return $this->effect;
    }
}
