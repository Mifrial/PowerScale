<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\State;

/**
 * Ветка characteristic_modify.
 */
final class CharacteristicModifyEffect implements StateEffect
{
    /**
     * Создаёт ветку.
     *
     * @param string $characteristicCode Характеристика.
     * @param int $amount Величина.
     * @param bool $perUnit На единицу.
     * @param array<int, string> $checkCodes Коды проверок.
     * @param array<int, string> $damageTypeCodes Коды типов урона.
     * @param array<int, string> $damageTypeGroups Группы типов урона.
     * @param array<int, string> $checkKeywords Признаки проверок.
     *
     * @return void
     */
    public function __construct(
        private readonly string $characteristicCode,
        private readonly int $amount,
        private readonly bool $perUnit,
        private readonly array $checkCodes = [],
        private readonly array $damageTypeCodes = [],
        private readonly array $damageTypeGroups = [],
        private readonly array $checkKeywords = [],
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'characteristic_modify';
    }

    /**
     * Характеристика.
     *
     * @return string Значение.
     */
    public function getCharacteristicCode(): string
    {
        return $this->characteristicCode;
    }

    /**
     * Величина.
     *
     * @return int Значение.
     */
    public function getAmount(): int
    {
        return $this->amount;
    }

    /**
     * На единицу.
     *
     * @return bool Значение.
     */
    public function isPerUnit(): bool
    {
        return $this->perUnit;
    }

    /**
     * Коды проверок.
     *
     * @return array<int, string> Значение.
     */
    public function getCheckCodes(): array
    {
        return $this->checkCodes;
    }

    /**
     * Коды типов урона.
     *
     * @return array<int, string> Значение.
     */
    public function getDamageTypeCodes(): array
    {
        return $this->damageTypeCodes;
    }

    /**
     * Группы типов урона.
     *
     * @return array<int, string> Значение.
     */
    public function getDamageTypeGroups(): array
    {
        return $this->damageTypeGroups;
    }

    /**
     * Признаки проверок.
     *
     * @return array<int, string> Значение.
     */
    public function getCheckKeywords(): array
    {
        return $this->checkKeywords;
    }
}
