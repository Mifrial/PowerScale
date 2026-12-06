<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Поля spec предмета, не порты DI.

namespace Mifrial\Roleplay\Rule\Dto\Spec\Item;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SpellCastEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Spec предмета: цена, врождённость, профиль блока, броня и щит.
 */
final class ItemSpec implements RuleSpec
{
    /**
     * Создаёт spec.
     *
     * @param string $category Категория.
     * @param int|null $costGm Цена в GM.
     * @param bool $innate Врождённость.
     * @param \Mifrial\Roleplay\Rule\Value\DimensionalNumber|null $weight Вес.
     * @param array<int, string> $specialRuleCodes Особые правила.
     * @param string|null $groupCode Группа.
     * @param string|null $proficiencyFamilyCode Семья владения.
     * @param int|null $magicConductor Проводник магии.
     * @param array<int, AdvantageModifier> $advantages Помехи предмета.
     * @param array<int, ItemCheckAdvantage> $checkAdvantages Помехи проверок.
     * @param ItemHands|null $occupyHands Слоты рук.
     * @param WeaponBlock|null $weapon Оружие.
     * @param ArmorBlock|null $armor Броня.
     * @param ShieldBlock|null $shield Щит.
     * @param BlockProfile|null $blockProfile Профиль блока.
     * @param array<int, AbilityGrant> $grants Гранты надетого предмета.
     * @param bool $projectile Признак снаряда.
     * @param ItemStorage|null $storage Хранилище магии или null.
     * @param bool $inventoryVisible Показывать строку в инвентаре.
     * @param int $manaCapacity Ёмкость маны без блока хранилища.
     * @param array<int, SpellCastEffect> $spellEffects Эффекты магического инструмента.
     *
     * @return void
     */
    public function __construct(
        private readonly string $category,
        private readonly ?int $costGm,
        private readonly bool $innate,
        private readonly ?DimensionalNumber $weight,
        private readonly array $specialRuleCodes,
        private readonly ?string $groupCode,
        private readonly ?string $proficiencyFamilyCode,
        private readonly ?int $magicConductor,
        private readonly array $advantages,
        private readonly array $checkAdvantages,
        private readonly ?ItemHands $occupyHands,
        private readonly ?WeaponBlock $weapon,
        private readonly ?ArmorBlock $armor,
        private readonly ?ShieldBlock $shield,
        private readonly ?BlockProfile $blockProfile,
        private readonly array $grants = [],
        private readonly bool $projectile = false,
        private readonly ?ItemStorage $storage = null,
        private readonly bool $inventoryVisible = true,
        private readonly int $manaCapacity = 0,
        private readonly array $spellEffects = [],
    ) {
    }

    /**
     * Тип правила.
     *
     * @return string Код.
     */
    public function getRuleType(): string
    {
        return 'item';
    }

    /**
     * Категория.
     *
     * @return string Код.
     */
    public function getCategory(): string
    {
        return $this->category;
    }

    /**
     * Цена в GM.
     *
     * @return int|null Число или null.
     */
    public function getCostGm(): ?int
    {
        return $this->costGm;
    }

    /**
     * Предмет врождённый.
     *
     * @return bool true, если innate.
     */
    public function isInnate(): bool
    {
        return $this->innate;
    }

    /**
     * Вес.
     *
     * @return \Mifrial\Roleplay\Rule\Value\DimensionalNumber|null Число или null.
     */
    public function getWeight(): ?DimensionalNumber
    {
        return $this->weight;
    }

    /**
     * Особые правила.
     *
     * @return array<int, string> Коды.
     */
    public function getSpecialRuleCodes(): array
    {
        return $this->specialRuleCodes;
    }

    /**
     * Группа.
     *
     * @return string|null Код или null.
     */
    public function getGroupCode(): ?string
    {
        return $this->groupCode;
    }

    /**
     * Семья владения.
     *
     * @return string|null Код или null.
     */
    public function getProficiencyFamilyCode(): ?string
    {
        return $this->proficiencyFamilyCode;
    }

    /**
     * Проводник магии.
     *
     * @return int|null Число или null.
     */
    public function getMagicConductor(): ?int
    {
        return $this->magicConductor;
    }

    /**
     * Помехи предмета.
     *
     * @return array<int, AdvantageModifier> Список.
     */
    public function getAdvantages(): array
    {
        return $this->advantages;
    }

    /**
     * Помехи проверок.
     *
     * @return array<int, ItemCheckAdvantage> Список.
     */
    public function getCheckAdvantages(): array
    {
        return $this->checkAdvantages;
    }

    /**
     * Слоты рук.
     *
     * @return ItemHands|null Слоты или null.
     */
    public function getOccupyHands(): ?ItemHands
    {
        return $this->occupyHands;
    }

    /**
     * Оружие.
     *
     * @return WeaponBlock|null Блок или null.
     */
    public function getWeapon(): ?WeaponBlock
    {
        return $this->weapon;
    }

    /**
     * Блок брони.
     *
     * @return ArmorBlock|null Блок или null.
     */
    public function getArmor(): ?ArmorBlock
    {
        return $this->armor;
    }

    /**
     * Блок щита.
     *
     * @return ShieldBlock|null Блок или null.
     */
    public function getShield(): ?ShieldBlock
    {
        return $this->shield;
    }

    /**
     * Профиль блока.
     *
     * @return BlockProfile|null Профиль или null.
     */
    public function getBlockProfile(): ?BlockProfile
    {
        return $this->blockProfile;
    }

    /**
     * Гранты предмета.
     *
     * @return array<int, AbilityGrant> Список.
     */
    public function getGrants(): array
    {
        return $this->grants;
    }

    /**
     * Признак снаряда.
     *
     * @return bool true, если предмет является боеприпасом.
     */
    public function isProjectile(): bool
    {
        return $this->projectile;
    }

    /**
     * Хранилище магии.
     *
     * @return ItemStorage|null Блок или null.
     */
    public function getStorage(): ?ItemStorage
    {
        return $this->storage;
    }

    /**
     * Показывать строку в инвентаре.
     *
     * @return bool true, если строка видима.
     */
    public function isInventoryVisible(): bool
    {
        return $this->inventoryVisible;
    }

    /**
     * Ёмкость маны без блока хранилища.
     *
     * @return int Ману максимум; 0 — предмет не хранит ману.
     */
    public function getManaCapacity(): int
    {
        return $this->manaCapacity;
    }

    /**
     * Эффекты магического инструмента.
     *
     * @return array<int, SpellCastEffect> Список.
     */
    public function getSpellEffects(): array
    {
        return $this->spellEffects;
    }
}
