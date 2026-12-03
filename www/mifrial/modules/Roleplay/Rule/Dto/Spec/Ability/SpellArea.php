<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Площадь заклинания: форма и источник размера.
 */
final class SpellArea
{
    /**
     * Поддержанные формы площади.
     */
    public const SHAPES = ['cone'];

    /**
     * Создаёт площадь.
     *
     * @param string $shape Форма: cone.
     * @param SpellEffectSource $size Источник размера; по умолчанию — мощь.
     *
     * @return void
     */
    public function __construct(
        private readonly string $shape,
        private readonly SpellEffectSource $size,
    ) {
    }

    /**
     * Форма.
     *
     * @return string Код.
     */
    public function getShape(): string
    {
        return $this->shape;
    }

    /**
     * Источник размера.
     *
     * @return SpellEffectSource Источник.
     */
    public function getSize(): SpellEffectSource
    {
        return $this->size;
    }
}
