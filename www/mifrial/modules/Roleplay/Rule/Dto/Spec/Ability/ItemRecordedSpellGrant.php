<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Грант записи заклинания в предмет: черта кладёт простейшее волшебство в доспех.
 */
final class ItemRecordedSpellGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param string $itemCode Код предмета-носителя записи.
     * @param string $spellCode Код записываемого заклинания.
     * @param bool $permanent Постоянный грант.
     *
     * @return void
     */
    public function __construct(
        private readonly string $itemCode,
        private readonly string $spellCode,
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
        return 'item_recorded_spell';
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
     * Код заклинания.
     *
     * @return string Значение.
     */
    public function getSpellCode(): string
    {
        return $this->spellCode;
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
