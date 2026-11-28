<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

/**
 * Отклонение расы или вида от шаблона тела.
 */
final class BodyItemOverride
{
    /**
     * Создаёт отклонение.
     *
     * @param string $itemCode Код предмета.
     * @param int $quantity Количество: 0 убирает предмет.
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
     * Количество. 0 убирает предмет.
     *
     * @return int Значение.
     */
    public function getQuantity(): int
    {
        return $this->quantity;
    }
}
