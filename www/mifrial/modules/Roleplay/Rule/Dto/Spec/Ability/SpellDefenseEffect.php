<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Эффект заклинания: временный слой защиты у кастера или прибавка к слотам предмета.
 */
final class SpellDefenseEffect implements SpellEffect
{
    /**
     * Создаёт эффект.
     *
     * @param string $sourceCode Источник слоя.
     * @param SpellEffectSource $value Источник величины.
     * @param string|null $targetItemCode Предмет, чьи слоты защиты усиливаются.
     *
     * @return void
     */
    public function __construct(
        private readonly string $sourceCode,
        private readonly SpellEffectSource $value,
        private readonly ?string $targetItemCode = null,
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

    /**
     * Предмет, чьи слоты защиты усиливаются.
     *
     * @return string|null Код предмета или null для отдельного слоя.
     */
    public function getTargetItemCode(): ?string
    {
        return $this->targetItemCode;
    }
}
