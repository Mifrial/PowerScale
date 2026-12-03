<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Скидка на положительную базовую цену карточек выбранных групп.
 */
final class PurchaseDiscountGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param array $groupCodes Коды групп карточек.
     * @param bool $positiveOnly Только положительная базовая цена.
     * @param int|float $fraction Доля скидки (0, 1].
     * @param bool $permanent Постоянный.
     *
     * @return void
     */
    public function __construct(
        private readonly array $groupCodes,
        private readonly bool $positiveOnly,
        private readonly int|float $fraction,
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
        return 'purchase_discount';
    }

    /**
     * Коды групп карточек.
     *
     * @return array Значение.
     */
    public function getGroupCodes(): array
    {
        return $this->groupCodes;
    }

    /**
     * Скидка только на положительную базовую цену.
     *
     * @return bool Значение.
     */
    public function isPositiveOnly(): bool
    {
        return $this->positiveOnly;
    }

    /**
     * Доля скидки (0, 1].
     *
     * @return int|float Значение.
     */
    public function getFraction(): int|float
    {
        return $this->fraction;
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
