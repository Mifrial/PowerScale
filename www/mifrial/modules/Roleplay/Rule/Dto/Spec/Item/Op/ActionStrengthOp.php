<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item\Op;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\ScalarFormula;

/**
 * Ветка action_strength.
 */
final class ActionStrengthOp implements ItemModifierOp
{
    /**
     * Создаёт ветку.
     *
     * @param string $field Поле.
     * @param int $delta Сдвиг.
     * @param array $profiles Профили.
     * @param array $damageTypeCodes Типы урона.
     * @param string $characteristicCode Характеристика силы действия.
     * @param ScalarFormula|null $deltaFormula Добавка к сдвигу или null.
     *
     * @return void
     */
    public function __construct(
        private readonly string $field,
        private readonly int $delta,
        private readonly array $profiles,
        private readonly array $damageTypeCodes,
        private readonly string $characteristicCode = 'strength',
        private readonly ?ScalarFormula $deltaFormula = null,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'action_strength';
    }

    /**
     * Поле.
     *
     * @return string Значение.
     */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * Сдвиг.
     *
     * @return int Значение.
     */
    public function getDelta(): int
    {
        return $this->delta;
    }

    /**
     * Профили.
     *
     * @return array Значение.
     */
    public function getProfiles(): array
    {
        return $this->profiles;
    }

    /**
     * Типы урона.
     *
     * @return array Значение.
     */
    public function getDamageTypeCodes(): array
    {
        return $this->damageTypeCodes;
    }

    /**
     * Характеристика силы действия.
     *
     * @return string Код.
     */
    public function getCharacteristicCode(): string
    {
        return $this->characteristicCode;
    }

    /**
     * Добавка к сдвигу формулой.
     *
     * @return ScalarFormula|null Узел или null.
     */
    public function getDeltaFormula(): ?ScalarFormula
    {
        return $this->deltaFormula;
    }
}
