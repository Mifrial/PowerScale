<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Грант модификатора предмета: врождённая или расовая правка чужого предмета.
 */
final class ItemModificationGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param string $itemCode Код предмета.
     * @param string $modifierCode Код правила item_modifier.
     * @param bool $permanent Постоянный грант.
     *
     * @return void
     */
    public function __construct(
        private readonly string $itemCode,
        private readonly string $modifierCode,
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
        return 'item_modification';
    }

    /**
     * Код предмета.
     *
     * @return string Значение.
     */
    public function getItemCode(): string
    {
        return $this->itemCode;
    }

    /**
     * Код модификатора.
     *
     * @return string Значение.
     */
    public function getModifierCode(): string
    {
        return $this->modifierCode;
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
