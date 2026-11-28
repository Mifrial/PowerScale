<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

/**
 * Часть тела в шаблоне: предмет и количество.
 */
final class BodyPlanItem
{
    /**
     * Создаёт строку шаблона.
     *
     * @param string $itemCode Код предмета.
     * @param int $quantity Количество.
     *
     * @return void
     */
    public function __construct(
        private readonly string $itemCode,
        private readonly int $quantity,
    ) {
    }

    /**
     * Код предмета.
     *
     * @return string Код.
     */
    public function getItemCode(): string
    {
        return $this->itemCode;
    }

    /**
     * Количество.
     *
     * @return int Значение.
     */
    public function getQuantity(): int
    {
        return $this->quantity;
    }
}
