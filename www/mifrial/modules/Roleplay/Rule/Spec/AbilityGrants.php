<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Spec;

use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityCodeGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\AbilityGrantBlock;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CharacteristicParameterGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CheckAdvantageGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\CheckEfficiencyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\InjuryThresholdAdjustGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemModificationGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemRecordedSpellGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\KeywordGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageAccessGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\MagicPathGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\MagicStudyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\MoneyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ProcessDistanceGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\PurchaseDiscountGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\PurchaseExtensionGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ResistanceGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ResourceGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ResourceLimitChangeGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SenseModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\SkillStudyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StateModifyGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\StudyPaths;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;

/**
 * Разбор блоков грантов способности.
 */
final class AbilityGrants
{
    /**
     * Блоки grants.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, AbilityGrantBlock> Блоки.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function blocks(array $document): array
    {
        $blocks = [];
        foreach (SpecShape::list($document, 'grants') as $row) {
            $blocks[] = self::block($row);
        }

        return $blocks;
    }

    /**
     * Плоский список грантов без блоков уровня.
     *
     * @param array<string|int, mixed> $document Документ.
     *
     * @return array<int, AbilityGrant> Гранты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function flat(array $document): array
    {
        $grants = [];
        foreach (SpecShape::list($document, 'grants') as $row) {
            $grants[] = self::one($row);
        }

        return $grants;
    }

    /**
     * Один грант.
     *
     * @param mixed $row Строка.
     *
     * @return AbilityGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    public static function one(mixed $row): AbilityGrant
    {
        $row = SpecShape::requireMap($row, 'grants');

        $type = SpecShape::string($row, 'type');
        $permanent = SpecShape::boolOr($row, 'permanent', true);

        return self::branch($type, $row, $permanent);
    }

    /**
     * Один блок уровня.
     *
     * @param mixed $row Строка.
     *
     * @return AbilityGrantBlock Блок.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function block(mixed $row): AbilityGrantBlock
    {
        $row = SpecShape::requireMap($row, 'grants');

        return new AbilityGrantBlock(SpecShape::int($row, 'level'), self::grants($row));
    }

    /**
     * Гранты блока.
     *
     * @param array<string, mixed> $row Блок.
     *
     * @return array<int, AbilityGrant> Гранты.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function grants(array $row): array
    {
        $grants = [];
        foreach (SpecShape::list($row, 'grants') as $grant) {
            $grants[] = self::one($grant);
        }

        return $grants;
    }

    /**
     * Ветка гранта.
     *
     * @param string $type Тип.
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return AbilityGrant Грант.
     *
     * @throws RuleSpecShapeException Если тип чужой.
     */
    private static function branch(string $type, array $row, bool $permanent): AbilityGrant
    {
        return match ($type) {
            'money' => self::money($row, $permanent),
            'characteristic' => self::characteristic($row, $permanent),
            'characteristic_parameter' => self::parameter($row, $permanent),
            'characteristic_modify' => self::modify($row, $permanent),
            'resource' => self::resource($row, $permanent),
            'resource_limit_change' => self::resourceChange($row, $permanent),
            'resistance' => self::resistance($row, $permanent),
            'sense_modify' => self::sense($row, $permanent),
            'state_modify' => self::state($row, $permanent),
            'ability' => self::ability($row, $permanent),
            'purchase_discount' => self::purchaseDiscount($row, $permanent),
            'purchase_extension' => self::purchaseExtension($row, $permanent),
            'keyword' => self::keyword($row, $permanent),
            'item' => self::item($row, $permanent),
            'item_modification' => new ItemModificationGrant(
                SpecShape::string($row, 'item_code'),
                SpecShape::string($row, 'modifier_code'),
                $permanent,
            ),
            'item_recorded_spell' => new ItemRecordedSpellGrant(
                SpecShape::string($row, 'item_code'),
                SpecShape::string($row, 'spell_code'),
                $permanent,
            ),
            'magic_path' => new MagicPathGrant(SpecShape::string($row, 'path_code'), $permanent),
            'magic_study' => self::magicStudy($row, $permanent),
            'skill_study' => self::skillStudy($row, $permanent),
            'process_distance_multiplier' => self::distance($row, $permanent),
            'check_advantage' => self::advantage($row, $permanent),
            'check_efficiency' => self::efficiency($row, $permanent),
            'injury_threshold_adjust' => self::injuryThreshold($row, $permanent),
            'lineage_access' => new LineageAccessGrant(self::uniqueCodes($row, 'codes'), $permanent),
            'lineage_modify' => self::lineageModify($row, $permanent),
            default => throw new RuleSpecShapeException('type'),
        };
    }

    /**
     * Правка родословной: x/n/t переопределяют параметры, x_add/n_factor правят относительно,
     * codes добавляют доступ.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return LineageModifyGrant Грант.
     *
     * @throws RuleSpecShapeException Если число или код неверны.
     */
    private static function lineageModify(array $row, bool $permanent): LineageModifyGrant
    {
        $x = SpecShape::optionalInt($row, 'x');
        $n = SpecShape::optionalInt($row, 'n');
        $t = SpecShape::optionalInt($row, 't');
        $xAdd = SpecShape::optionalInt($row, 'x_add');
        $nFactor = SpecShape::optionalInt($row, 'n_factor');
        if (
            ($x !== null && $x < 1)
            || ($n !== null && $n < 1)
            || ($t !== null && $t < 0)
            || ($xAdd !== null && $xAdd < 0)
            || ($nFactor !== null && $nFactor < 1)
            || ($x !== null && $xAdd !== null)
            || ($n !== null && $nFactor !== null)
        ) {
            throw new RuleSpecShapeException('lineage_modify');
        }

        return new LineageModifyGrant($x, $n, $t, self::uniqueCodes($row, 'codes'), $permanent, $xAdd, $nFactor);
    }

    /**
     * Коды: непустые строки без повторов.
     *
     * @param array<string, mixed> $row Объект.
     * @param string $key Ключ.
     *
     * @return array<int, string> Коды.
     *
     * @throws RuleSpecShapeException Если код пуст или повторяется.
     */
    private static function uniqueCodes(array $row, string $key): array
    {
        $seen = [];
        $codes = [];
        foreach (SpecShape::stringList($row, $key) as $code) {
            if ($code === '' || isset($seen[$code])) {
                throw new RuleSpecShapeException($key);
            }

            $seen[$code] = true;
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * Денежный грант.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return MoneyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function money(array $row, bool $permanent): MoneyGrant
    {
        return new MoneyGrant(
            SpecShape::int($row, 'fixed'),
            SpecShape::int($row, 'percent'),
            SpecShape::string($row, 'apply'),
            $permanent,
        );
    }

    /**
     * Грант характеристики.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return CharacteristicGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function characteristic(array $row, bool $permanent): CharacteristicGrant
    {
        return new CharacteristicGrant(
            SpecShape::string($row, 'characteristic_code'),
            DimensionalNumbers::characteristic($row, 'value'),
            $permanent,
        );
    }

    /**
     * Параметр характеристики.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return CharacteristicParameterGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function parameter(array $row, bool $permanent): CharacteristicParameterGrant
    {
        return new CharacteristicParameterGrant(
            SpecShape::string($row, 'characteristic_code'),
            SpecShape::string($row, 'parameter_code'),
            SpecShape::int($row, 'per_unit'),
            $permanent,
        );
    }

    /**
     * Модификатор характеристики.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return CharacteristicModifyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function modify(array $row, bool $permanent): CharacteristicModifyGrant
    {
        return new CharacteristicModifyGrant(
            SpecShape::string($row, 'characteristic_code'),
            SpecShape::string($row, 'source_code'),
            SpecShape::stringList($row, 'check_codes'),
            Formulas::scalar($row, 'amount'),
            $permanent,
            SpecShape::stringList($row, 'damage_type_codes'),
            SpecShape::stringList($row, 'damage_type_groups'),
        );
    }

    /**
     * Грант ресурса.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return ResourceGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function resource(array $row, bool $permanent): ResourceGrant
    {
        return new ResourceGrant(
            SpecShape::string($row, 'resource_code'),
            AbilityGrantValues::intOrNumber($row, 'limit'),
            $permanent,
        );
    }

    /**
     * Изменение лимита ресурса.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return ResourceLimitChangeGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function resourceChange(array $row, bool $permanent): ResourceLimitChangeGrant
    {
        return new ResourceLimitChangeGrant(
            SpecShape::string($row, 'resource_code'),
            SpecShape::string($row, 'source_code'),
            Formulas::scalar($row, 'amount'),
            $permanent,
        );
    }

    /**
     * Сопротивление.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return ResistanceGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function resistance(array $row, bool $permanent): ResistanceGrant
    {
        return new ResistanceGrant(
            SpecShape::string($row, 'damage_type_code'),
            SpecShape::string($row, 'source_code'),
            AbilityGrantValues::resistanceValue($row),
            $permanent,
            SpecShape::bool($row, 'protects_internal'),
        );
    }

    /**
     * Модификатор чувства.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return SenseModifyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function sense(array $row, bool $permanent): SenseModifyGrant
    {
        return new SenseModifyGrant(
            SpecShape::string($row, 'sense_code'),
            SpecShape::string($row, 'source_code'),
            SpecShape::optionalString($row, 'status'),
            SpecShape::optionalString($row, 'treat_as_good_down_to'),
            Formulas::scalar($row, 'amount'),
            $permanent,
        );
    }

    /**
     * Модификатор состояния.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return StateModifyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function state(array $row, bool $permanent): StateModifyGrant
    {
        return StateModifies::grant($row, $permanent);
    }

    /**
     * Грант способности.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return AbilityCodeGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function ability(array $row, bool $permanent): AbilityCodeGrant
    {
        return new AbilityCodeGrant(SpecShape::string($row, 'ability_code'), SpecShape::int($row, 'level'), $permanent);
    }

    /**
     * Продление покупки из дополнительного бюджета.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return PurchaseExtensionGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function purchaseExtension(array $row, bool $permanent): PurchaseExtensionGrant
    {
        return new PurchaseExtensionGrant(
            SpecShape::string($row, 'ability_code'),
            SpecShape::string($row, 'parameter_code'),
            SpecShape::string($row, 'zone_code'),
            SpecShape::optionalInt($row, 'extra_levels'),
            SpecShape::int($row, 'per_unit'),
            $permanent,
        );
    }

    /**
     * Скидка на положительную базовую цену карточек выбранных групп.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return PurchaseDiscountGrant Грант.
     *
     * @throws RuleSpecShapeException Если обязательное поле отсутствует, доля вне (0, 1] или код неверен.
     */
    private static function purchaseDiscount(array $row, bool $permanent): PurchaseDiscountGrant
    {
        if (!SpecShape::has($row, 'positive_only')) {
            throw new RuleSpecShapeException('positive_only');
        }

        if (!SpecShape::has($row, 'fraction')) {
            throw new RuleSpecShapeException('fraction');
        }

        $groupCodes = self::uniqueCodes($row, 'group_codes');
        if ($groupCodes === []) {
            throw new RuleSpecShapeException('group_codes');
        }

        $fraction = SpecShape::number($row, 'fraction');
        if ($fraction <= 0 || $fraction > 1) {
            throw new RuleSpecShapeException('purchase_discount');
        }

        return new PurchaseDiscountGrant(
            $groupCodes,
            SpecShape::bool($row, 'positive_only'),
            $fraction,
            $permanent,
        );
    }

    /**
     * Признак.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return KeywordGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function keyword(array $row, bool $permanent): KeywordGrant
    {
        return new KeywordGrant(SpecShape::string($row, 'keyword_code'), SpecShape::bool($row, 'remove'), $permanent);
    }

    /**
     * Предмет.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return ItemGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function item(array $row, bool $permanent): ItemGrant
    {
        return new ItemGrant(
            SpecShape::string($row, 'item_code'),
            SpecShape::int($row, 'quantity'),
            $permanent,
            self::itemParameters($row, 'parameters'),
            self::itemParameters($row, 'payload'),
        );
    }

    /**
     * Параметры экземпляра предмета: код экземпляра → код параметра способности.
     *
     * @param array<string, mixed> $row Объект.
     * @param string $key Ключ блока.
     *
     * @return array<string, string> Карта.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function itemParameters(array $row, string $key): array
    {
        $raw = SpecShape::object($row, $key);
        if ($raw === null) {
            return [];
        }

        $parameters = [];
        foreach ($raw as $code => $value) {
            if ($code === '' || !is_string($value) || $value === '') {
                throw new RuleSpecShapeException($key);
            }

            $parameters[$code] = $value;
        }

        return $parameters;
    }

    /**
     * Изучение магии.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return MagicStudyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function magicStudy(array $row, bool $permanent): MagicStudyGrant
    {
        $paths = StudyPaths::optional($row, 'paths');
        $pathCode = SpecShape::optionalString($row, 'path_code') ?? '';
        if ($paths === null && $pathCode !== '') {
            $paths = StudyPaths::fromList([$pathCode], 'paths');
        }

        if ($paths === null && array_key_exists('path_code', $row)) {
            $paths = StudyPaths::none();
        }

        if ($paths === null) {
            throw new RuleSpecShapeException('paths');
        }

        return new MagicStudyGrant(
            $paths,
            Formulas::scalar($row, 'max_cost'),
            SpecShape::optionalInt($row, 'max_instances'),
            SpecShape::optionalInt($row, 'paid_cost'),
            $permanent,
            SpecShape::optionalString($row, 'scope') ?? '',
            $pathCode,
        );
    }

    /**
     * Изучение навыка.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return SkillStudyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function skillStudy(array $row, bool $permanent): SkillStudyGrant
    {
        return new SkillStudyGrant(
            SpecShape::stringList($row, 'ability_codes'),
            SpecShape::int($row, 'max_level'),
            SpecShape::int($row, 'paid_cost'),
            SpecShape::optionalInt($row, 'max_instances'),
            $permanent,
        );
    }

    /**
     * Дистанция процесса.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return ProcessDistanceGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function distance(array $row, bool $permanent): ProcessDistanceGrant
    {
        return new ProcessDistanceGrant(
            SpecShape::string($row, 'ability_code'),
            SpecShape::int($row, 'multiplier'),
            $permanent,
        );
    }

    /**
     * Преимущество проверки.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return CheckAdvantageGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function advantage(array $row, bool $permanent): CheckAdvantageGrant
    {
        return new CheckAdvantageGrant(
            SpecShape::int($row, 'amount'),
            SpecShape::stringList($row, 'check_codes'),
            SpecShape::optionalString($row, 'source_code'),
            $permanent,
        );
    }

    /**
     * Эффективность проверки.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return CheckEfficiencyGrant Грант.
     *
     * @throws RuleSpecShapeException Если форма чужая.
     */
    private static function efficiency(array $row, bool $permanent): CheckEfficiencyGrant
    {
        return new CheckEfficiencyGrant(
            SpecShape::int($row, 'amount'),
            SpecShape::stringList($row, 'check_codes'),
            SpecShape::optionalString($row, 'source_code'),
            $permanent,
        );
    }

    /**
     * Сдвиг порога последствий увечья.
     *
     * @param array<string, mixed> $row Объект.
     * @param bool $permanent Постоянный.
     *
     * @return InjuryThresholdAdjustGrant Грант.
     *
     * @throws RuleSpecShapeException Если имя порога неизвестно.
     */
    private static function injuryThreshold(array $row, bool $permanent): InjuryThresholdAdjustGrant
    {
        $threshold = SpecShape::string($row, 'threshold');
        if (!in_array($threshold, MaimThresholds::names(), true)) {
            throw new RuleSpecShapeException('threshold');
        }

        return new InjuryThresholdAdjustGrant(
            $threshold,
            SpecShape::int($row, 'amount'),
            $permanent,
        );
    }
}
