<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

/**
 * Ветка resistance.
 */
final class ResistanceOp implements ItemModifierOp
{
    /**
     * Создаёт ветку.
     *
     * @param string $damageTypeCode Тип урона.
     * @param string $mode Режим.
     * @param int $value Значение.
     * @param int|null $size Сдвиг размера при add.
     * @param int|null $durability Надёжность нового слоя.
     *
     * @return void
     */
    public function __construct(
        private readonly string $damageTypeCode,
        private readonly string $mode,
        private readonly int $value,
        private readonly ?int $size = null,
        private readonly ?int $durability = null,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'resistance';
    }

    /**
     * Тип урона.
     *
     * @return string Значение.
     */
    public function getDamageTypeCode(): string
    {
        return $this->damageTypeCode;
    }

    /**
     * Режим.
     *
     * @return string Значение.
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Значение.
     *
     * @return int Значение.
     */
    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Сдвиг размера при add.
     *
     * @return int|null Значение или null.
     */
    public function getSize(): ?int
    {
        return $this->size;
    }

    /**
     * Надёжность нового слоя.
     *
     * @return int|null Значение или null.
     */
    public function getDurability(): ?int
    {
        return $this->durability;
    }
}
