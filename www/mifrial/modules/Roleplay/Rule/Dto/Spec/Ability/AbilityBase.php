<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh
// Поля базы способности, не порты DI; сложность — сумма геттеров.

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Effect\ActionEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Hit\HitResolution;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;

/**
 * Общие поля способности, кроме ветки type.
 */
final class AbilityBase
{
    /**
     * Создаёт базу.
     *
     * @param array<string, AbilityZone> $zones Цены по зонам.
     * @param array<int, array{level: int, requirements: array<int, AbilityRequirement>}> $requirements Требования.
     * @param array<int, AbilityGrantBlock> $grantBlocks Гранты.
     * @param array<int, ActionEffect> $actionEffects Эффекты.
     * @param array<int, AbilityParameter> $parameters Параметры.
     * @param string|null $parentAbilityCode Родитель.
     * @param string|null $attackMode Режим атаки.
     * @param int|null $minTotalActionCost Нижняя цена ОД.
     * @param int|null $strikeCount Число ударов.
     * @param bool $distinctWeapons Разное оружие.
     * @param bool $sameWeapon Одно оружие.
     * @param int|null $minWeapons Минимум экземпляров.
     * @param int|null $maxWeapons Максимум экземпляров.
     * @param bool $liftParentMaxWeapons Снять потолок родителя.
     * @param int|null $maxTargets Максимум целей.
     * @param int|null $wideTargetCheckAdvantage Дельта помехи за лишнюю цель.
     * @param string|null $combatAction Роль в бою.
     * @param bool $peakConcentration Пик концентрации.
     * @param bool $willFocus Воля.
     * @param bool $longTension Долгая концентрация.
     * @param bool $multiple Множественный навык.
     * @param string|null $weaponItemCode Предмет оружия.
     * @param string|null $groupCode Группа.
     * @param string|null $domainRef Справочник домена.
     * @param string|null $knowledgeTemplateField Шаблон знания.
     * @param string|null $parentKnowledgeField Фильтр знания.
     * @param int|null $movementStepSizeDelta Шаг.
     * @param int|null $baseSizeDelta Сдвиг размера базы.
     * @param HitResolution|null $hitResolution Доставка попадания.
     * @param PushSpec|null $push Толчок.
     * @param SpellUpgrade|null $spellUpgrade Улучшение заклинания.
     * @param SpellSaturation|null $spellSaturation Насыщение.
     * @param NextCastDifficulty|null $nextCastDifficulty Следующая сложность.
     * @param SpellTouch|null $spellTouch Касание.
     * @param CoverAlly|null $coverAlly Прикрытие.
     * @param KnownAttackDefense|null $knownAttackDefense Известная атака.
     * @param StrikeUpgrade|null $strikeUpgrade Улучшение удара.
     * @param AbilityAggregate|null $aggregate Агрегат уровня.
     * @param DerivedLevel|null $derivedLevel Производный уровень.
     * @param DodgeRangedPenalty|null $dodgeRangedPenalty Штраф уклонения от дальней атаки.
     * @param CharacteristicNumber|null $dodgeEfficiency Эффективность уклона.
     * @param string|null $dodgeSoak Код характеристики смягчения.
     * @param ProcessCloseSpec|null $closesParentProcess Закрытие процесса-родителя.
     * @param ReactionModifier|null $reaction Когда карточку можно объявить реакцией.
     * @param ManeuverModifier|null $maneuver Обманный манёвр или null.
     * @param StrikeManeuver|null $strikeManeuver Объявленный манёвр при ударе или null.
     * @param ManeuverBoost|null $maneuverBoost Усиление манёвра или null.
     * @param StudyPaths|null $study Правило изучения пути или null.
     * @param SpellSourcePower|null $spellSourcePower Бонус к мощи источника или null.
     * @param bool $concomitant Сопутствующее действие.
     * @param array<int, SceneVfxCue> $vfx Визуальные эффекты способности.
     *
     * @return void
     */
    public function __construct(// phpcs:ignore MifrialCodingStandard.Metrics.MethodQuality.MethodTooLong -- конструктор перечисляет 47 полей спеки.
        private readonly array $zones,
        private readonly array $requirements,
        private readonly array $grantBlocks,
        private readonly array $actionEffects,
        private readonly array $parameters,
        private readonly ?string $parentAbilityCode,
        private readonly ?string $attackMode,
        private readonly ?int $minTotalActionCost,
        private readonly ?int $strikeCount,
        private readonly bool $distinctWeapons,
        private readonly bool $sameWeapon,
        private readonly ?int $minWeapons,
        private readonly ?int $maxWeapons,
        private readonly bool $liftParentMaxWeapons,
        private readonly ?int $maxTargets,
        private readonly ?int $wideTargetCheckAdvantage,
        private readonly ?string $combatAction,
        private readonly bool $peakConcentration,
        private readonly bool $willFocus,
        private readonly bool $longTension,
        private readonly bool $multiple,
        private readonly ?string $weaponItemCode,
        private readonly ?string $groupCode,
        private readonly ?string $domainRef,
        private readonly ?string $knowledgeTemplateField,
        private readonly ?string $parentKnowledgeField,
        private readonly ?int $movementStepSizeDelta,
        private readonly ?int $baseSizeDelta,
        private readonly ?HitResolution $hitResolution,
        private readonly ?PushSpec $push,
        private readonly ?SpellUpgrade $spellUpgrade,
        private readonly ?SpellSaturation $spellSaturation,
        private readonly ?NextCastDifficulty $nextCastDifficulty,
        private readonly ?SpellTouch $spellTouch,
        private readonly ?CoverAlly $coverAlly,
        private readonly ?KnownAttackDefense $knownAttackDefense,
        private readonly ?StrikeUpgrade $strikeUpgrade,
        private readonly ?AbilityAggregate $aggregate,
        private readonly ?DerivedLevel $derivedLevel,
        private readonly ?DodgeRangedPenalty $dodgeRangedPenalty = null,
        private readonly ?CharacteristicNumber $dodgeEfficiency = null,
        private readonly ?string $dodgeSoak = null,
        private readonly ?ProcessCloseSpec $closesParentProcess = null,
        private readonly ?ReactionModifier $reaction = null,
        private readonly ?ManeuverModifier $maneuver = null,
        private readonly ?StrikeManeuver $strikeManeuver = null,
        private readonly ?ManeuverBoost $maneuverBoost = null,
        private readonly ?StudyPaths $study = null,
        private readonly ?SpellSourcePower $spellSourcePower = null,
        private readonly bool $concomitant = false,
        private readonly array $vfx = [],
    ) {
    }

    /**
     * Блоки грантов.
     *
     * @return array<int, AbilityGrantBlock> Блоки.
     */
    public function getGrantBlocks(): array
    {
        return $this->grantBlocks;
    }

    /**
     * Родитель.
     *
     * @return string|null Код или null.
     */
    public function getParentAbilityCode(): ?string
    {
        return $this->parentAbilityCode;
    }

    /**
     * Зоны цен.
     *
     * @return array<string, AbilityZone> Зоны.
     */
    public function getZones(): array
    {
        return $this->zones;
    }

    /**
     * Требования.
     *
     * @return array<int, array{level: int, requirements: array<int, AbilityRequirement>}> Требования.
     */
    public function getRequirements(): array
    {
        return $this->requirements;
    }

    /**
     * Эффекты действия.
     *
     * @return array<int, ActionEffect> Эффекты.
     */
    public function getActionEffects(): array
    {
        return $this->actionEffects;
    }

    /**
     * Параметры.
     *
     * @return array<int, AbilityParameter> Параметры.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Режим атаки.
     *
     * @return string|null single, wide или null.
     */
    public function getAttackMode(): ?string
    {
        return $this->attackMode;
    }

    /**
     * Нижняя цена действия.
     *
     * @return int|null Очки или null.
     */
    public function getMinTotalActionCost(): ?int
    {
        return $this->minTotalActionCost;
    }

    /**
     * Число ударов.
     *
     * @return int|null Число или null.
     */
    public function getStrikeCount(): ?int
    {
        return $this->strikeCount;
    }

    /**
     * Удары разным оружием.
     *
     * @return bool true, если да.
     */
    public function isDistinctWeapons(): bool
    {
        return $this->distinctWeapons;
    }

    /**
     * Несколько экземпляров одного оружия.
     *
     * @return bool true, если да.
     */
    public function isSameWeapon(): bool
    {
        return $this->sameWeapon;
    }

    /**
     * Минимум экземпляров.
     *
     * @return int|null Число или null.
     */
    public function getMinWeapons(): ?int
    {
        return $this->minWeapons;
    }

    /**
     * Максимум экземпляров.
     *
     * @return int|null Число или null.
     */
    public function getMaxWeapons(): ?int
    {
        return $this->maxWeapons;
    }

    /**
     * Снять потолок родителя.
     *
     * @return bool true, если да.
     */
    public function isLiftParentMaxWeapons(): bool
    {
        return $this->liftParentMaxWeapons;
    }

    /**
     * Максимум целей.
     *
     * @return int|null Число или null.
     */
    public function getMaxTargets(): ?int
    {
        return $this->maxTargets;
    }

    /**
     * Дельта помехи за каждую лишнюю цель.
     *
     * @return int|null Значение или null.
     */
    public function getWideTargetCheckAdvantage(): ?int
    {
        return $this->wideTargetCheckAdvantage;
    }

    /**
     * Роль в бою.
     *
     * @return string|null Код или null.
     */
    public function getCombatAction(): ?string
    {
        return $this->combatAction;
    }

    /**
     * Штраф к эффективности уклонения от дальней атаки.
     *
     * @return DodgeRangedPenalty|null Штраф или null.
     */
    public function getDodgeRangedPenalty(): ?DodgeRangedPenalty
    {
        return $this->dodgeRangedPenalty;
    }

    /**
     * Эффективность уклона.
     *
     * @return CharacteristicNumber|null Число или null.
     */
    public function getDodgeEfficiency(): ?CharacteristicNumber
    {
        return $this->dodgeEfficiency;
    }

    /**
     * Код характеристики смягчения реакции. Нет поля — смягчения нет.
     *
     * @return string|null Код или null.
     */
    public function getDodgeSoak(): ?string
    {
        return $this->dodgeSoak;
    }

    /**
     * Пик концентрации.
     *
     * @return bool true, если включён.
     */
    public function isPeakConcentration(): bool
    {
        return $this->peakConcentration;
    }

    /**
     * Фокус воли.
     *
     * @return bool true, если включён.
     */
    public function isWillFocus(): bool
    {
        return $this->willFocus;
    }

    /**
     * Долгая концентрация.
     *
     * @return bool true, если включена.
     */
    public function isLongTension(): bool
    {
        return $this->longTension;
    }

    /**
     * Множественный навык.
     *
     * @return bool true, если да.
     */
    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * Код предмета оружия.
     *
     * @return string|null Код или null.
     */
    public function getWeaponItemCode(): ?string
    {
        return $this->weaponItemCode;
    }

    /**
     * Код группы.
     *
     * @return string|null Код или null.
     */
    public function getGroupCode(): ?string
    {
        return $this->groupCode;
    }

    /**
     * Справочник домена.
     *
     * @return string|null Код или null.
     */
    public function getDomainRef(): ?string
    {
        return $this->domainRef;
    }

    /**
     * Изучение в рамках пути. Нет правила — null.
     *
     * @return StudyPaths|null Набор путей или null.
     */
    public function getStudy(): ?StudyPaths
    {
        return $this->study;
    }

    /**
     * Шаблон знания.
     *
     * @return string|null Поле или null.
     */
    public function getKnowledgeTemplateField(): ?string
    {
        return $this->knowledgeTemplateField;
    }

    /**
     * Фильтр знания родителя.
     *
     * @return string|null Поле или null.
     */
    public function getParentKnowledgeField(): ?string
    {
        return $this->parentKnowledgeField;
    }

    /**
     * Сдвиг размера шага.
     *
     * @return int|null Число или null.
     */
    public function getMovementStepSizeDelta(): ?int
    {
        return $this->movementStepSizeDelta;
    }

    /**
     * Сдвиг размера базы.
     *
     * @return int|null Число или null.
     */
    public function getBaseSizeDelta(): ?int
    {
        return $this->baseSizeDelta;
    }

    /**
     * Доставка попадания.
     *
     * @return HitResolution|null Доставка или null.
     */
    public function getHitResolution(): ?HitResolution
    {
        return $this->hitResolution;
    }

    /**
     * Толчок.
     *
     * @return PushSpec|null Толчок или null.
     */
    public function getPush(): ?PushSpec
    {
        return $this->push;
    }

    /**
     * Улучшение заклинания.
     *
     * @return SpellUpgrade|null Улучшение или null.
     */
    public function getSpellUpgrade(): ?SpellUpgrade
    {
        return $this->spellUpgrade;
    }

    /**
     * Насыщение.
     *
     * @return SpellSaturation|null Насыщение или null.
     */
    public function getSpellSaturation(): ?SpellSaturation
    {
        return $this->spellSaturation;
    }

    /**
     * Следующая сложность.
     *
     * @return NextCastDifficulty|null Сложность или null.
     */
    public function getNextCastDifficulty(): ?NextCastDifficulty
    {
        return $this->nextCastDifficulty;
    }

    /**
     * Касание.
     *
     * @return SpellTouch|null Касание или null.
     */
    public function getSpellTouch(): ?SpellTouch
    {
        return $this->spellTouch;
    }

    /**
     * Прикрытие союзника.
     *
     * @return CoverAlly|null Прикрытие или null.
     */
    public function getCoverAlly(): ?CoverAlly
    {
        return $this->coverAlly;
    }

    /**
     * Защита от известной атаки.
     *
     * @return KnownAttackDefense|null Защита или null.
     */
    public function getKnownAttackDefense(): ?KnownAttackDefense
    {
        return $this->knownAttackDefense;
    }

    /**
     * Улучшение удара.
     *
     * @return StrikeUpgrade|null Улучшение или null.
     */
    public function getStrikeUpgrade(): ?StrikeUpgrade
    {
        return $this->strikeUpgrade;
    }

    /**
     * Агрегат уровня.
     *
     * @return AbilityAggregate|null Агрегат или null.
     */
    public function getAggregate(): ?AbilityAggregate
    {
        return $this->aggregate;
    }

    /**
     * Производный уровень.
     *
     * @return DerivedLevel|null Уровень или null.
     */
    public function getDerivedLevel(): ?DerivedLevel
    {
        return $this->derivedLevel;
    }

    /**
     * Закрытие процесса-родителя этой карточкой.
     *
     * @return ProcessCloseSpec|null Описание или null.
     */
    public function getClosesParentProcess(): ?ProcessCloseSpec
    {
        return $this->closesParentProcess;
    }

    /**
     * Когда карточка может быть объявлена реакцией.
     *
     * @return ReactionModifier|null Реакция или null.
     */
    public function getReaction(): ?ReactionModifier
    {
        return $this->reaction;
    }

    /**
     * Обманный манёвр.
     *
     * @return ManeuverModifier|null Манёвр или null.
     */
    public function getManeuver(): ?ManeuverModifier
    {
        return $this->maneuver;
    }

    /**
     * Объявленный манёвр при ударе.
     *
     * @return StrikeManeuver|null Манёвр или null.
     */
    public function getStrikeManeuver(): ?StrikeManeuver
    {
        return $this->strikeManeuver;
    }

    /**
     * Усиление объявленного манёвра.
     *
     * @return ManeuverBoost|null Усиление или null.
     */
    public function getManeuverBoost(): ?ManeuverBoost
    {
        return $this->maneuverBoost;
    }

    /**
     * Бонус к потолку мощи источника.
     *
     * @return SpellSourcePower|null Бонус или null.
     */
    public function getSpellSourcePower(): ?SpellSourcePower
    {
        return $this->spellSourcePower;
    }

    /**
     * Сопутствующее действие.
     *
     * @return bool true, если цена копится прогрессом.
     */
    public function isConcomitant(): bool
    {
        return $this->concomitant;
    }

    /**
     * Визуальные эффекты способности.
     *
     * @return array<int, SceneVfxCue> Эффекты.
     */
    public function getVfx(): array
    {
        return $this->vfx;
    }
}
