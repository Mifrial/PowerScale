<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

/**
 * Продление покупки параметра способности за счёт дополнительного бюджета.
 */
final class PurchaseExtensionGrant implements AbilityGrant
{
    /**
     * Создаёт грант.
     *
     * @param string $abilityCode Код продлеваемой способности.
     * @param string $parameterCode Код параметра покупки.
     * @param string $zoneCode Код дополнительной зоны.
     * @param int|null $extraLevels Предел уровней продления; null — потолка нет, предел из карточки правила.
     * @param int $perUnit Цена одного уровня продления.
     * @param bool $permanent Постоянный грант.
     *
     * @return void
     */
    public function __construct(
        private readonly string $abilityCode,
        private readonly string $parameterCode,
        private readonly string $zoneCode,
        private readonly ?int $extraLevels,
        private readonly int $perUnit,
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
        return 'purchase_extension';
    }

    /**
     * Код продлеваемой способности.
     *
     * @return string Значение.
     */
    public function getAbilityCode(): string
    {
        return $this->abilityCode;
    }

    /**
     * Код параметра покупки.
     *
     * @return string Значение.
     */
    public function getParameterCode(): string
    {
        return $this->parameterCode;
    }

    /**
     * Код дополнительной зоны.
     *
     * @return string Значение.
     */
    public function getZoneCode(): string
    {
        return $this->zoneCode;
    }

    /**
     * Число уровней продления; null — потолка нет, предел из карточки правила.
     *
     * @return int|null Значение.
     */
    public function getExtraLevels(): ?int
    {
        return $this->extraLevels;
    }

    /**
     * Цена одного уровня продления.
     *
     * @return int Значение.
     */
    public function getPerUnit(): int
    {
        return $this->perUnit;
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
