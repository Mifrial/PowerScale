<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Эффект заклинания: временный слой защиты у кастера.
 */
final class SpellDefenseEffect implements SpellEffect
{
    /**
     * Создаёт эффект.
     *
     * @param string $sourceCode Источник слоя.
     * @param SpellEffectSource $value Источник величины.
     *
     * @return void
     */
    public function __construct(
        private readonly string $sourceCode,
        private readonly SpellEffectSource $value,
    ) {
    }

    /**
     * Тип эффекта.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'defense';
    }

    /**
     * Источник слоя.
     *
     * @return string Код.
     */
    public function getSourceCode(): string
    {
        return $this->sourceCode;
    }

    /**
     * Источник величины.
     *
     * @return SpellEffectSource Значение.
     */
    public function getValue(): SpellEffectSource
    {
        return $this->value;
    }
}
