<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;

/**
 * Выбранный на каст магический инструмент.
 */
final class GameSpellCastInstrument
{
    /**
     * Создаёт инструмент.
     *
     * @param int $inventoryId Строка инвентаря.
     * @param string $code Код предмета.
     * @param string $name Название.
     * @param array<int, SpellCastEffect> $effects Эффекты предмета.
     *
     * @return void
     */
    public function __construct(
        private readonly int $inventoryId,
        private readonly string $code,
        private readonly string $name,
        private readonly array $effects,
    ) {
    }

    /**
     * Строка инвентаря.
     *
     * @return int Id.
     */
    public function getInventoryId(): int
    {
        return $this->inventoryId;
    }

    /**
     * Код предмета.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Название.
     *
     * @return string Имя.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Эффекты.
     *
     * @return array<int, SpellCastEffect> Список.
     */
    public function getEffects(): array
    {
        return $this->effects;
    }
}
