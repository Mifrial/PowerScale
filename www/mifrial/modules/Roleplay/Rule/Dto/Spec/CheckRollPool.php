<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec;

/**
 * Фиксированный пул проверки без характеристики.
 */
final class CheckRollPool
{
    /**
     * Создаёт пул.
     *
     * @param int $diceCount Число кубов.
     * @param int|null $dieFaces Граней у куба или null — глобальные.
     * @param int $size Размер.
     *
     * @return void
     */
    public function __construct(
        private readonly int $diceCount,
        private readonly ?int $dieFaces,
        private readonly int $size,
    ) {
    }

    /**
     * Число кубов.
     *
     * @return int Значение.
     */
    public function getDiceCount(): int
    {
        return $this->diceCount;
    }

    /**
     * Граней у куба.
     *
     * @return int|null Значение.
     */
    public function getDieFaces(): ?int
    {
        return $this->dieFaces;
    }

    /**
     * Размер.
     *
     * @return int Значение.
     */
    public function getSize(): int
    {
        return $this->size;
    }
}
