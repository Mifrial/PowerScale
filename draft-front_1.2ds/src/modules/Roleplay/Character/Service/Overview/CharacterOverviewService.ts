import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpec } from '@/modules/Roleplay/Rule/Dto/RuleSpec';
import type { CharacteristicSpec } from '@/modules/Roleplay/Rule/Dto/CharacteristicSpec';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { ActionComponent } from '@/modules/Roleplay/Rule/Dto/Ability/ActionComponent';
import type { SpellDuration } from '@/modules/Roleplay/Rule/Dto/Ability/SpellDuration';
import type { SpellValue } from '@/modules/Roleplay/Rule/Dto/Ability/SpellValue';
import type { CharacteristicGroup } from '@/modules/Roleplay/Rule/Enum/CharacteristicGroup';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { CharacteristicValue } from '@/modules/Roleplay/Character/Dto/CharacteristicValue';
import type { CharacteristicModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicModifier';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CharacterOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacterOverview';
import type { CharacteristicOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacteristicOverview';
import type { DerivedCharacteristicOverview } from '@/modules/Roleplay/Character/Dto/Overview/DerivedCharacteristicOverview';
import type { CombatOverview } from '@/modules/Roleplay/Character/Dto/Overview/CombatOverview';
import type { ResourceOverview } from '@/modules/Roleplay/Character/Dto/Overview/ResourceOverview';
import type { ResourceLimitOverview } from '@/modules/Roleplay/Character/Dto/Overview/ResourceLimitOverview';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { MiscItemOverview } from '@/modules/Roleplay/Character/Dto/Overview/MiscItemOverview';
import type { AbilityOverview } from '@/modules/Roleplay/Character/Dto/Overview/AbilityOverview';
import type { InventoryItemOverview } from '@/modules/Roleplay/Character/Dto/Overview/InventoryItemOverview';
import type { OverviewModifier } from '@/modules/Roleplay/Character/Dto/Overview/OverviewModifier';
import type { DefenseOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DefenseArmorOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DefenseLineOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DefenseRuntimeBonus } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DefenseShieldOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { DefenseTierOverview } from '@/modules/Roleplay/Character/Dto/Overview/DefenseOverview';
import type { RuntimeDefenseValue } from '@/modules/Roleplay/Character/Dto/RuntimeDefenseValue';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { WeaponProfile } from '@/modules/Roleplay/Rule/Dto/Item/WeaponProfile';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import { CHARACTERISTIC_BASE_RANGE } from '@/modules/Roleplay/Character/Constant/CHARACTERISTIC_BASE_RANGE';
import { moneyBreakdownLabel } from '@/modules/Roleplay/Character/Utils/moneyBreakdown';
import { CharacterReferenceService } from '@/modules/Roleplay/Character/Service/CharacterReferenceService';
import {
  derivedCharacteristicService,
  itemModifierService,
  aggregateSourceDeltasService,
  formatStateEffectsService,
  spellDurationLabelService,
  raceSpecService,
} from '@/modules/Roleplay/Rule/init';
import { DAMAGE_TYPE_FORMS } from '@/modules/Roleplay/Rule/Constant/DAMAGE_TYPE_FORMS';
import type { ItemLabels } from '@/modules/Roleplay/Character/Constant/ITEM_LABELS';
import { ITEM_LABELS } from '@/modules/Roleplay/Character/Constant/ITEM_LABELS';
import { stateRuntimeEffectsService } from '@/modules/Roleplay/Character/Service/Instance/stateRuntimeEffectsService';
import { liveActionPointsLimitService } from '@/modules/Roleplay/Character/Service/Instance/liveActionPointsLimitService';
import { racialInnateGearService } from '@/modules/Roleplay/Character/Service/Instance/racialInnateGearService';
import { grantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';
import { weaponAttackRangeService } from '@/modules/Roleplay/Character/Service/Instance/weaponAttackRangeService';
import { movementContextService } from '@/modules/Roleplay/Character/Service/Instance/movementContextService';
import { characterHandsService } from '@/modules/Roleplay/Character/Service/Instance/characterHandsService';
import { DEFAULT_FALLOFF } from '@/modules/Roleplay/Character/Constant/Weapon/DEFAULT_FALLOFF';
import { CHARACTERISTIC_STRENGTH_CODE } from '@/modules/Roleplay/Rule/Constant/Characteristic/CHARACTERISTIC_STRENGTH_CODE';
import { WEAPON_PROFILE_LABELS } from '@/modules/Roleplay/Character/Constant/WEAPON_PROFILE_LABELS';
import { formulaLabel } from '@/modules/Roleplay/Character/Utils/formulaLabel';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { StateEntryOverview } from '@/modules/Roleplay/Character/Dto/Overview/StateOverview';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import { stateParametersService } from '@/modules/Roleplay/Character/Service/Instance/stateParametersService';
import { stateInstanceViewService } from '@/modules/Roleplay/Character/Service/Instance/stateInstanceViewService';
import type { ResolvedReference } from '@/modules/Roleplay/Character/Dto/Overview/ResolvedReference';
import { activeStateEffects } from '@/modules/Roleplay/Character/Utils/State/activeStateEffects';

/**
 * Собирает display-модель вкладки «Обзор» из версии персонажа (ссылки + вычисленное)
 * и правил ревизии. Версия — источник фактов (итоги), правила — источник имён/формул/категорий.
 */
export class CharacterOverviewService {
  constructor(
    private readonly formula: FormulaEvaluationService = new FormulaEvaluationService(),
    private readonly itemLabels: ItemLabels = ITEM_LABELS,
    private readonly derivedCharacteristics = derivedCharacteristicService,
    private readonly itemModifiers = itemModifierService,
    private readonly stateEffects = formatStateEffectsService,
    private readonly runtimeEffects = stateRuntimeEffectsService,
    private readonly liveActionPoints = liveActionPointsLimitService,
    private readonly racialInnateGear = racialInnateGearService,
    private readonly weaponAttackRange = weaponAttackRangeService,
    private readonly hands = characterHandsService,
    private readonly sourceDeltas = aggregateSourceDeltasService,
  ) {}

  /**
   * Кэш обзоров по идентичности версии листа.
   *
   * Версия — снимок: любое изменение приходит новым объектом, поэтому ссылка
   * надёжно различает «тот же лист». Правила и ключевые слова входят в ключ,
   * чтобы смена ревизии пересобирала обзор. Результат считается read-only.
   */
  private readonly buildCache = new WeakMap<
    CharacterVersion,
    { rules: Rule[]; keywordsKey: string; result: CharacterOverview }[]
  >();

  /** Кэш краткого листа для боёв: `combatActionPoints` зовёт его на каждого участника. */
  private readonly summaryCache = new WeakMap<
    CharacterVersion,
    {
      rules: Rule[];
      result: {
        characteristics: CharacteristicOverview[];
        abilities: AbilityOverview[];
        resources: ResourceOverview[];
      };
    }[]
  >();

  build(version: CharacterVersion, rules: Rule[], keywords: readonly Keyword[] = []): CharacterOverview {
    const keywordsKey = keywords.map((keyword) => keyword.code).join('|');
    const entries = this.buildCache.get(version);
    const cached = entries?.find((entry) => entry.rules === rules && entry.keywordsKey === keywordsKey);
    if (cached !== undefined) return cached.result;

    const result = this.buildOverview(version, rules, keywords);
    const entry = { rules, keywordsKey, result };
    this.buildCache.set(version, entries === undefined ? [entry] : [...entries, entry]);

    return result;
  }

  private buildOverview(version: CharacterVersion, rules: Rule[], keywords: readonly Keyword[]): CharacterOverview {
    const { synced, reference, withStates, context } = this.prepared(version, rules);
    const resources = this.buildResources(synced, reference, rules, withStates);
    const abilities = this.buildAbilities(synced, reference);
    const inventory = this.buildInventory(synced, reference);

    return {
      characteristics: withStates.filter((overview) => overview.group !== 'combat' && overview.group !== 'base'),
      combat: this.buildCombat(synced, withStates, reference, keywords),
      resources,
      abilities,
      misc: this.buildMisc(synced),
      inventory,
      defense: this.buildDefense(synced, reference, keywords, context),
      attacks: this.buildAttacks(synced, reference, context, rules, undefined, keywords),
      states: this.buildStates(synced, reference),
    };
  }

  /** Все характеристики с итогом база+модификаторы — для краткой карточки листа. */
  sheetSummary(
    version: CharacterVersion,
    rules: Rule[],
  ): { characteristics: CharacteristicOverview[]; abilities: AbilityOverview[]; resources: ResourceOverview[] } {
    const entries = this.summaryCache.get(version);
    const cached = entries?.find((entry) => entry.rules === rules);
    if (cached !== undefined) return cached.result;

    const result = this.buildSheetSummary(version, rules);
    const entry = { rules, result };
    this.summaryCache.set(version, entries === undefined ? [entry] : [...entries, entry]);

    return result;
  }

  private buildSheetSummary(
    version: CharacterVersion,
    rules: Rule[],
  ): { characteristics: CharacteristicOverview[]; abilities: AbilityOverview[]; resources: ResourceOverview[] } {
    const { synced, reference, withStates } = this.prepared(version, rules);

    return {
      characteristics: withStates,
      abilities: this.buildAbilities(synced, reference),
      resources: this.buildResources(synced, reference, rules, withStates),
    };
  }

  /** Урон/пробитие профиля с силой действия, урезанной за дистанцию. */
  attackAtDistance(
    version: CharacterVersion,
    rules: Rule[],
    itemRuleCode: string,
    profileType: 'strike' | 'throw' | 'shoot',
    distanceIpari: number,
    profileIndex?: number,
    actionCharacteristicModifier = 0,
    instanceIndex?: number,
    keywords: readonly Keyword[] = [],
  ): AttackOverview | null {
    const { synced, reference, context } = this.prepared(version, rules);

    return (
      this.buildAttacks(
        synced,
        reference,
        context,
        rules,
        {
          itemRuleCode,
          profileType,
          distanceIpari,
          actionCharacteristicModifier,
        },
        keywords,
      ).find(
        (item) =>
          item.itemRuleCode === itemRuleCode &&
          item.profileType === profileType &&
          (profileIndex === undefined || item.profileIndex === profileIndex) &&
          (instanceIndex === undefined || (item.instanceIndex ?? 0) === instanceIndex),
      ) ?? null
    );
  }

  private prepared(
    version: CharacterVersion,
    rules: Rule[],
  ): {
    synced: CharacterVersion;
    reference: CharacterReferenceService;
    withStates: CharacteristicOverview[];
    context: FormulaContext;
  } {
    const synced = this.racialInnateGear.applyRacialInnateGear(version, rules);
    const reference = new CharacterReferenceService(rules, synced.spaceCode, synced.rulesRevision);
    const abilityLevels = this.maxAbilityLevelsByRuleId(synced.abilities);
    const coreList = synced.characteristics.map((value) =>
      this.buildCharacteristicCore(value, reference, abilityLevels, synced),
    );
    const byCode = new Map<string, CharacteristicOverview>();
    for (const overview of coreList) {
      const rule = reference.ruleByCode(overview.ruleCode);
      if (rule) byCode.set(rule.code, overview);
    }
    this.recomputeDerivedValues(coreList, byCode);
    const allCharacteristics = coreList.map((overview) => {
      if (overview.derived === null) return overview;

      return { ...overview, derived: this.buildDerived(overview.derived.formula, byCode) };
    });
    const stateEffects = this.runtimeEffects.accumulateStateEffects(version.states, rules, version);
    const withStateLeaves = allCharacteristics.map((overview) => {
      const rule = reference.ruleByCode(overview.ruleCode);
      const amount = rule ? (stateEffects.characteristicDeltas.get(rule.code) ?? 0) : 0;
      if (!amount || this.stateDeltaAlreadyStored(overview, amount, reference)) return overview;
      const value = new DimensionalNumber(overview.value).modify(amount, CHARACTERISTIC_BASE_RANGE).value;

      return {
        ...overview,
        value,
        valueLabel: new DimensionalNumber(value).toString(),
        delta: overview.delta + amount,
      };
    });
    const byState = new Map<string, CharacteristicOverview>();
    for (const overview of withStateLeaves) {
      const rule = reference.ruleByCode(overview.ruleCode);
      if (rule) byState.set(rule.code, overview);
    }
    this.recomputeDerivedValues(withStateLeaves, byState);
    const withStates = withStateLeaves.map((overview) => {
      if (overview.derived === null) return overview;

      return { ...overview, derived: this.buildDerived(overview.derived.formula, byState) };
    });

    return { synced, reference, withStates, context: this.buildFormulaContext(withStates, synced, reference) };
  }

  private buildFormulaContext(
    coreList: CharacteristicOverview[],
    version: CharacterVersion,
    reference: CharacterReferenceService,
  ): FormulaContext {
    const characteristicValues = new Map<string, DimensionalNumberValue>();
    for (const overview of coreList) {
      const rule = reference.ruleByCode(overview.ruleCode);
      if (rule) characteristicValues.set(rule.code, overview.value);
    }

    const abilityLevels = new Map<string, number>();
    for (const ability of version.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      const current = abilityLevels.get(rule.code) ?? 0;
      if (ability.level > current) abilityLevels.set(rule.code, ability.level);
    }

    return { characteristicValues, abilityLevels };
  }

  private buildCharacteristicCore(
    value: CharacteristicValue,
    reference: CharacterReferenceService,
    abilityLevels: Map<string, number>,
    version: CharacterVersion,
  ): CharacteristicOverview {
    const resolved = reference.resolve(value.ruleCode);
    const spec = this.characteristicSpecOf(resolved.rule);
    const formula = spec?.formula ?? null;
    const modifiers = value.modifiers
      .filter((modifier) => this.limitModifierIsLive(modifier, version))
      .map((modifier) => this.buildModifier(modifier, reference, abilityLevels));
    const permanent = this.aggregateModifiers(modifiers.filter((modifier) => modifier.scope === null));
    const delta = permanent.reduce((sum, modifier) => sum + modifier.delta, 0);
    const uncapped: DimensionalNumberValue =
      value.value ?? new DimensionalNumber(value.base).modify(delta, CHARACTERISTIC_BASE_RANGE).value;
    const computedValue = this.applyCharacteristicLimits(uncapped, permanent);

    return {
      ruleCode: value.ruleCode,
      name: resolved.name,
      shortName: null,
      base: value.base,
      baseLabel: new DimensionalNumber(value.base).toString(),
      value: computedValue,
      valueLabel: new DimensionalNumber(computedValue).toString(),
      delta,
      href: resolved.href,
      isResolved: resolved.isResolved,
      group: this.groupOf(spec),
      subtitle: null,
      modifiers: permanent,
      conditionalModifiers: modifiers.filter((modifier) => modifier.scope !== null),
      derived: formula === null ? null : { formula, label: null, bases: [] },
    };
  }

  /** Потолок экипировки не в delta: значение — min(база+моды, самый жёсткий limit). */
  private applyCharacteristicLimits(
    value: DimensionalNumberValue,
    modifiers: OverviewModifier[],
  ): DimensionalNumberValue {
    let current = value;
    for (const modifier of modifiers) {
      if (modifier.limit == null) continue;
      if (new DimensionalNumber(current).compare(new DimensionalNumber(modifier.limit)) > 0) {
        current = modifier.limit;
      }
    }

    return current;
  }

  /** Потолок с предмета, который уже снят, не показываем и не применяем. */
  private limitModifierIsLive(modifier: CharacteristicModifier, version: CharacterVersion): boolean {
    if (modifier.limit == null) return true;
    if (modifier.sourceRuleCode == null) return true;

    return version.inventory.some((item) => item.equipped && item.ruleCode === modifier.sourceRuleCode);
  }

  /** Штраф состояния уже лежит в модификаторах листа — повторно не сдвигаем. */
  private stateDeltaAlreadyStored(
    overview: CharacteristicOverview,
    amount: number,
    reference: CharacterReferenceService,
  ): boolean {
    const stored = overview.modifiers
      .filter(
        (modifier) =>
          modifier.sourceRuleCode !== null && reference.ruleByCode(modifier.sourceRuleCode)?.type === 'state',
      )
      .reduce((sum, modifier) => sum + modifier.delta, 0);

    return stored === amount;
  }

  /** Производные — min/max живых баз (после потолков), не снимок в версии. */
  private recomputeDerivedValues(
    coreList: CharacteristicOverview[],
    byCode: Map<string, CharacteristicOverview>,
  ): void {
    for (const overview of coreList) {
      if (overview.derived === null) continue;
      const next = this.derivedCharacteristics.evaluateDerivedValue(
        overview.derived.formula,
        (code) => byCode.get(code)?.value,
      );
      if (next === null) continue;
      overview.value = next;
      overview.valueLabel = new DimensionalNumber(next).toString();
    }
  }

  private groupOf(spec: CharacteristicSpec | null): CharacteristicGroup {
    return spec?.group ?? 'primary';
  }

  private buildDerived(formula: string, byCode: Map<string, CharacteristicOverview>): DerivedCharacteristicOverview {
    const bases = this.derivedCodes(formula)
      .map((code) => byCode.get(code))
      .filter((base): base is CharacteristicOverview => base !== undefined);

    const label = bases.length >= 2 ? `${this.derivedOperatorLabel(formula)} →` : null;

    return { formula, label, bases };
  }

  private derivedOperatorLabel(formula: string): string {
    const match = formula.trim().match(/^(min|max)\(/i);

    return match?.[1].toLowerCase() === 'max' ? 'Максимальная из' : 'Минимальная из';
  }

  private derivedCodes(formula: string): string[] {
    const match = formula.match(/^(min|max)\(\s*([^,]+)\s*,\s*([^)]+)\)$/i);
    if (!match) return [];

    return [match[2].trim(), match[3].trim()];
  }

  private buildModifier(
    modifier: CharacteristicModifier,
    reference: CharacterReferenceService,
    abilityLevels: Map<string, number>,
  ): OverviewModifier {
    const source = modifier.sourceRuleCode === null ? null : reference.resolve(modifier.sourceRuleCode);
    const target = reference.ruleByCode(modifier.target);

    const stateSource = source?.rule?.type === 'state';

    return {
      source: stateSource
        ? `Состояние (${source?.name ?? modifier.sourceRuleCode})`
        : (modifier.sourceLabel ?? source?.name ?? 'Персонаж'),
      sourceRuleCode: modifier.sourceRuleCode,
      sourceHref: source?.href ?? null,
      sourceResolved: source?.isResolved ?? false,
      sourceRole: source?.rule ? this.sourceRoleOf(source.rule.type) : null,
      sourceLevel: modifier.sourceRuleCode === null ? null : (abilityLevels.get(modifier.sourceRuleCode) ?? null),
      delta: modifier.delta,
      target: target?.name ?? modifier.target,
      targetHref: target ? reference.href(target.code) : null,
      scope: modifier.scope,
      limit: modifier.limit ?? null,
      limitFormula: modifier.limitFormula ?? null,
    };
  }

  private sourceRoleOf(ruleType: string): string | null {
    switch (ruleType) {
      case 'ability':
        return 'от мастерства';
      case 'item':
        return 'от предмета';
      case 'race':
        return 'от расы';
      case 'species':
        return 'от вида';
      case 'state':
        return null;
      default:
        return 'от правила';
    }
  }

  /**
   * Выжившие модификаторы листа. Пустой source не склеивается; отбор delta — у AggregateSourceDeltasService.
   * Потолок с нулевым delta в сумму не входит, но остаётся: им режется значение.
   */
  private aggregateModifiers(modifiers: OverviewModifier[]): OverviewModifier[] {
    const limits = modifiers.filter((modifier) => modifier.delta === 0 && modifier.limit != null);
    const selected = this.sourceDeltas
      .aggregateSourceDeltas(
        modifiers.map((modifier) => ({ source_code: modifier.sourceRuleCode, delta: modifier.delta, modifier })),
      )
      .map((entry) => entry.modifier);

    return [...selected, ...limits];
  }

  private buildCombat(
    version: CharacterVersion,
    allCharacteristics: CharacteristicOverview[],
    reference: CharacterReferenceService,
    keywords: readonly Keyword[] = [],
  ): CombatOverview | null {
    const profilesOf = (overview: CharacteristicOverview): ('strike' | 'throw' | 'shoot')[] => {
      const spec = reference.ruleByCode(overview.ruleCode)?.spec;
      if (!spec || typeof spec !== 'object' || !('weapon_mastery' in spec)) return [];

      return spec.weapon_mastery?.profiles ?? [];
    };
    const meleeStat = allCharacteristics.find((overview) => profilesOf(overview).includes('strike'));
    const rangedStat = allCharacteristics.find((overview) =>
      profilesOf(overview).some((profile) => profile === 'throw' || profile === 'shoot'),
    );
    const proficiencyLevels = this.proficiencyLevelsOf(version, reference);

    const melee = meleeStat
      ? {
          stat: { ...meleeStat, shortName: 'Общее' },
          weapons: this.combatWeaponTiles(
            version,
            meleeStat,
            reference,
            'melee',
            profilesOf(meleeStat),
            proficiencyLevels,
            keywords,
          ),
        }
      : null;
    const ranged = rangedStat
      ? {
          stat: { ...rangedStat, shortName: 'Общее' },
          weapons: this.combatWeaponTiles(
            version,
            rangedStat,
            reference,
            'ranged',
            profilesOf(rangedStat),
            proficiencyLevels,
            keywords,
          ),
        }
      : null;
    if (!melee && !ranged) return null;

    return { melee, ranged };
  }

  /** Уровень «Владения оружием» по семьям: код/имя семьи → максимальный уровень среди экземпляров. */
  private proficiencyLevelsOf(version: CharacterVersion, reference: CharacterReferenceService): Map<string, number> {
    const result = new Map<string, number>();
    for (const ability of version.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      const spec = rule?.type === 'ability' ? (rule.spec as { domain_ref?: string | null } | undefined) : undefined;
      if (spec?.domain_ref !== 'weapon-family') continue;
      const family = ability.domainCode ?? ability.domain;
      if (!family) continue;
      const current = result.get(family) ?? 0;
      if (ability.level > current) result.set(family, ability.level);
    }

    return result;
  }

  /**
   * Тайлы мастерства экипированного оружия секции: база стата + бонус владения семьи.
   * Бонус владения в базовый стат не суммируется (R15) — только на тайле конкретного оружия.
   */
  private combatWeaponTiles(
    version: CharacterVersion,
    stat: CharacteristicOverview,
    reference: CharacterReferenceService,
    combat: 'melee' | 'ranged',
    profiles: ('strike' | 'throw' | 'shoot')[],
    proficiencyLevels: Map<string, number>,
    keywords: readonly Keyword[] = [],
  ): CharacteristicOverview[] {
    const result: CharacteristicOverview[] = [];
    for (const item of version.inventory) {
      if (!item.equipped || item.ruleCode === null) continue;
      const rule = reference.ruleByCode(item.ruleCode);
      const spec = this.effectiveSpecOf(item, reference, keywords, version);
      if (!spec?.weapon) continue;
      if (!spec.weapon.weapon_profiles.some((profile) => profiles.includes(profile.type))) continue;

      const familyCode = spec.proficiency_family_code ?? null;
      const bonus = familyCode === null ? 0 : (proficiencyLevels.get(familyCode) ?? 0);
      result.push(this.buildCombatWeaponTile(rule?.name ?? item.ruleCode, bonus, stat, combat));
    }

    return result;
  }

  private buildCombatWeaponTile(
    weaponName: string,
    bonus: number,
    stat: CharacteristicOverview,
    combat: 'melee' | 'ranged',
  ): CharacteristicOverview {
    const weaponModifier: OverviewModifier = {
      source: 'Владение оружием',
      sourceRuleCode: null,
      sourceHref: null,
      sourceResolved: true,
      sourceRole: 'от владения оружием',
      sourceLevel: bonus > 0 ? bonus : null,
      delta: bonus,
      target: stat.name,
      targetHref: stat.href,
      scope: null,
    };
    const aggregated = this.aggregateModifiers([...stat.modifiers, weaponModifier]);
    const delta = aggregated.reduce((sum, modifier) => sum + modifier.delta, 0);
    const value: DimensionalNumberValue = new DimensionalNumber(stat.base).modify(
      delta,
      CHARACTERISTIC_BASE_RANGE,
    ).value;

    return {
      // Секция в ruleCode, чтобы одинаковое оружие ближнего/дальнего боя не сливалось (избранное/броски).
      ruleCode: `combat:${combat}:${weaponName}`,
      name: weaponName,
      shortName: weaponName,
      base: stat.base,
      baseLabel: stat.baseLabel,
      value,
      valueLabel: new DimensionalNumber(value).toString(),
      delta,
      href: stat.href,
      isResolved: stat.isResolved,
      group: 'combat',
      subtitle: null,
      modifiers: aggregated,
      conditionalModifiers: stat.conditionalModifiers,
      derived: null,
    };
  }

  private buildResources(
    version: CharacterVersion,
    reference: CharacterReferenceService,
    rules: Rule[],
    characteristics: CharacteristicOverview[],
  ): ResourceOverview[] {
    const resources: ResourceOverview[] = [];

    for (const resource of version.resources) {
      const rule = reference.ruleByCode(resource.ruleCode);
      const autoAdd = rule?.type === 'resource' && (rule.spec as ResourceSpec | undefined)?.auto_add === true;
      let max = this.resourceMax(resource);
      if (autoAdd) {
        const values = new Map<string, DimensionalNumberValue>();
        for (const characteristic of characteristics) {
          const characteristicRule = reference.ruleByCode(characteristic.ruleCode);
          if (characteristicRule) values.set(characteristicRule.code, characteristic.value);
        }
        const live = this.liveActionPoints.liveAutoResourceView(version, rules, values, resource);
        if (live !== null) {
          max = { base: live.limit, size: resource.base.size };
          resources.push({
            ruleCode: resource.ruleCode,
            name: reference.resolve(resource.ruleCode).name,
            current: resource.current,
            currentLabel: new DimensionalNumber(resource.current).toString(),
            max,
            maxLabel: new DimensionalNumber(max).toString(),
            base: resource.base,
            baseLabel: new DimensionalNumber(resource.base).toString(),
            bonuses: live.bonuses,
            href: reference.resolve(resource.ruleCode).href,
            isResolved: reference.resolve(resource.ruleCode).isResolved,
          });
          continue;
        }
      }
      // Лимит 0: авто-ресурс (ОД) рендерится всегда (персонаж не может действовать, но ресурс есть);
      // не-авто ресурс с лимитом 0 — у персонажа отсутствует (D38), не показываем.
      if (max.base === 0 && !autoAdd) continue;

      const resolved = reference.resolve(resource.ruleCode);

      resources.push({
        ruleCode: resource.ruleCode,
        name: resolved.name,
        current: resource.current,
        currentLabel: new DimensionalNumber(resource.current).toString(),
        max,
        maxLabel: new DimensionalNumber(max).toString(),
        base: resource.base,
        baseLabel: new DimensionalNumber(resource.base).toString(),
        bonuses: this.buildResourceBonuses(resource, reference),
        href: resolved.href,
        isResolved: resolved.isResolved,
      });
    }

    return resources;
  }

  private resourceMax(resource: ResourceValue): DimensionalNumberValue {
    const delta = resource.bonuses.reduce((sum, bonus) => sum + bonus.delta, 0);

    return { base: Math.max(0, resource.base.base + delta), size: resource.base.size };
  }

  private buildResourceBonuses(resource: ResourceValue, reference: CharacterReferenceService): ResourceLimitOverview[] {
    return resource.bonuses
      .filter((bonus) => bonus.delta !== 0)
      .map((bonus) => {
        const sourceRule = bonus.sourceRuleCode === null ? null : reference.ruleByCode(bonus.sourceRuleCode);

        return {
          source: sourceRule?.name ?? bonus.sourceLabel ?? bonus.sourceRuleCode ?? '',
          sourceRuleCode: bonus.sourceRuleCode,
          sourceHref: bonus.sourceRuleCode === null ? null : reference.href(bonus.sourceRuleCode),
          delta: bonus.delta,
        };
      });
  }

  private maxAbilityLevelsByRuleId(abilities: CharacterVersion['abilities']): Map<string, number> {
    const levels = new Map<string, number>();
    for (const ability of abilities) {
      const current = levels.get(ability.ruleCode) ?? 0;
      if (ability.level > current) levels.set(ability.ruleCode, ability.level);
    }

    return levels;
  }

  private buildAbilities(version: CharacterVersion, reference: CharacterReferenceService): AbilityOverview[] {
    const collapsed = this.collapseAbilityRows(version.abilities, reference);
    const existingKeys = new Set(collapsed.map((ability) => this.abilityInstanceKey(ability, reference)));
    const racialAutomaticCodes = this.racialAutomaticCodes(version, reference);
    for (const rule of reference.rules()) {
      const spec = this.abilitySpecOf(rule);
      if (!spec || spec.type === 'group' || spec.multiple === true || existingKeys.has(rule.code)) {
        continue;
      }

      const isAutomaticZone = Object.values(spec.zones ?? {}).some((cost) => cost?.kind === 'automatic');
      const isRacialAutomatic =
        racialAutomaticCodes.has(rule.code) &&
        (spec.type === 'action' || spec.type === 'process' || spec.type === 'spell');
      if (!isAutomaticZone && !isRacialAutomatic) {
        continue;
      }

      collapsed.push({ ruleCode: rule.code, level: 1 });
      existingKeys.add(rule.code);
    }

    return collapsed.map((ability) => {
      const resolved = reference.resolve(ability.ruleCode);
      const spec = this.abilitySpecOf(resolved.rule);
      const type = spec?.type ?? null;
      const domainLabel = this.abilityDomainLabel(ability, reference);

      let actionOdCost: DimensionalNumberValue | number | null = null;
      let spellCastCost: DimensionalNumberValue | number | null = null;
      let spellDurationLabel: string | null = null;
      let spellPowerLabel: string | null = null;
      let spellControlLabel: string | null = null;

      if (spec?.type === 'action') {
        actionOdCost = this.actionPointsCost(spec.action_components, this.turnResourceCode(reference.rules()));
      } else if (spec?.type === 'spell') {
        spellCastCost = this.actionPointsCost(spec.action_components, this.turnResourceCode(reference.rules()));
        spellDurationLabel =
          spec.spell.duration.type === 'sustained'
            ? spellDurationLabelService.action(spec.spell.duration)
            : this.spellDurationLabel(spec.spell.duration);
        spellPowerLabel = this.spellValueLabel(spec.spell.power);
        spellControlLabel = this.spellValueLabel(spec.spell.control);
      }

      return {
        ruleCode: ability.ruleCode,
        instanceKey: this.abilityInstanceKey(ability, reference),
        name: resolved.name,
        domainLabel,
        level: ability.level,
        hasParameters: ability.parameters !== undefined && Object.keys(ability.parameters).length > 0,
        type,
        description: resolved.rule?.description ?? '',
        keywordIds: resolved.rule?.keywordIds ?? [],
        actionOdCost,
        spellCastCost,
        spellDurationLabel,
        spellPowerLabel,
        spellControlLabel,
        href: resolved.href,
        isResolved: resolved.isResolved,
      };
    });
  }

  /**
   * Автоматические коды способностей расы и её предков-видов.
   *
   * Раса может дать карточку без `automatic`-зоны. Такие коды не попадают
   * в `abilityLevels`, но доступны уровнем 1 — как в редакторе и на сервере.
   *
   * @param version Версия персонажа.
   * @param reference Ссылки правил.
   *
   * @returns Коды автоматических способностей.
   */
  private racialAutomaticCodes(version: CharacterVersion, reference: CharacterReferenceService): Set<string> {
    if (!version.raceRuleCode) return new Set();

    const rulesByCode = new Map(reference.rules().map((rule) => [rule.code, rule]));

    return new Set(
      raceSpecService.automaticAbilities(version.raceRuleCode, rulesByCode).map((ref) => ref.ability_code),
    );
  }

  /** Одна строка на способность; у multiple — на экземпляр домена. Уровень — максимум среди дублей. */
  private collapseAbilityRows(
    abilities: CharacterVersion['abilities'],
    reference: CharacterReferenceService,
  ): CharacterVersion['abilities'] {
    const byKey = new Map<string, CharacterVersion['abilities'][number]>();
    for (const ability of abilities) {
      const key = this.abilityInstanceKey(ability, reference);
      const current = byKey.get(key);
      if (!current || ability.level > current.level) byKey.set(key, ability);
    }

    return [...byKey.values()];
  }

  private abilityInstanceKey(
    ability: CharacterVersion['abilities'][number],
    reference: CharacterReferenceService,
  ): string {
    const spec = this.abilitySpecOf(reference.ruleByCode(ability.ruleCode));
    if (spec && spec.type !== 'group' && spec.multiple === true) {
      return `${ability.ruleCode}:${ability.domainCode ?? ''}:${ability.domain ?? ''}`;
    }

    return ability.ruleCode;
  }

  private abilityDomainLabel(
    ability: CharacterVersion['abilities'][number],
    reference: CharacterReferenceService,
  ): string | null {
    if (ability.domain) return ability.domain;
    if (!ability.domainCode) return null;

    return reference.ruleByCode(ability.domainCode)?.name ?? ability.domainCode;
  }

  /** Сумма стоимости в очках авто-ресурса по компонентам действия. */
  private turnResourceCode(rules: Rule[]): string {
    return (
      rules.find((item) => {
        if (item.type !== 'resource') return false;
        const spec = item.spec as ResourceSpec | undefined;

        return spec?.auto_add === true;
      })?.code ?? ''
    );
  }

  private actionPointsCost(
    components: ActionComponent[],
    resourceCode: string,
  ): DimensionalNumberValue | number | null {
    if (!resourceCode) return null;
    const actionPoints = components.filter(
      (component): component is Extract<ActionComponent, { type: 'resource' }> =>
        component.type === 'resource' && component.resource_code === resourceCode,
    );
    if (actionPoints.length === 0) return null;
    if (actionPoints.length === 1) {
      const amount = actionPoints[0].amount;

      return typeof amount === 'object' && 'type' in amount ? null : amount;
    }

    let total = new DimensionalNumber({ base: 0, size: 0 });
    for (const component of actionPoints) {
      if (typeof component.amount === 'object' && 'type' in component.amount) return null;
      const amount = typeof component.amount === 'number' ? { base: component.amount, size: 0 } : component.amount;
      total = total.add(new DimensionalNumber(amount));
    }

    return total.value;
  }

  /** Компактный label длительности заклинания. */
  private spellValueLabel(value: SpellValue): string {
    if ('parameter_code' in value) {
      return `${value.parameter_code}↑`;
    }

    return new DimensionalNumber(value).toString();
  }

  private spellDurationLabel(duration: SpellDuration): string {
    const base =
      duration.type === 'instant'
        ? 'Мгновенное'
        : duration.type === 'lingering'
          ? 'Длительное'
          : duration.type === 'refreshable'
            ? 'Обновляемое'
            : 'Поддерживаемое';
    if (duration.type === 'instant' || !duration.limit) return base;

    const unitLabel = ({ turn: 'ход', minute: 'мин', hour: 'час' } as Record<string, string>)[duration.limit.unit];

    return `${base} (${this.formatCostAmount(duration.limit.value)} ${unitLabel ?? duration.limit.unit})`;
  }

  private formatCostAmount(amount: DimensionalNumberValue | number): string {
    if (typeof amount === 'number') return String(amount);

    return new DimensionalNumber(amount).toString();
  }

  private buildMisc(version: CharacterVersion): MiscItemOverview[] {
    const olHave = version.points.olTotal - version.points.olSpent;
    // ОР без лимита (orTotal null) — остаток не считается, показывается «потрачено X» без итога.
    const orHave =
      version.points.orTotal === null ? version.points.orSpent : version.points.orTotal - version.points.orSpent;
    const orSubtitle =
      version.points.orTotal === null
        ? `потрачено ${version.points.orSpent}`
        : `потрачено ${version.points.orSpent} / всего ${version.points.orTotal}`;

    return [
      {
        code: 'os',
        label: 'Очки создания',
        valueLabel: String(version.points.osSpent),
        subtitle: 'потрачено при создании',
      },
      {
        code: 'ol',
        label: 'Очки личности',
        valueLabel: String(olHave),
        subtitle: `потрачено ${version.points.olSpent} / всего ${version.points.olTotal}`,
      },
      {
        code: 'or',
        label: 'Очки развития',
        valueLabel: String(orHave),
        subtitle: orSubtitle,
      },
      {
        code: 'money',
        label: 'Деньги',
        valueLabel: `${version.money} гм`,
        subtitle: moneyBreakdownLabel(version.money),
      },
    ];
  }

  private buildInventory(version: CharacterVersion, reference: CharacterReferenceService): InventoryItemOverview[] {
    return version.inventory.map((item) => {
      // Кастомный «предмет мастера» (ruleCode null): имя/описание задаёт мастер, правила нет.
      if (item.ruleCode === null) {
        return {
          id: item.id,
          ruleCode: null,
          name: item.name ?? 'Предмет мастера',
          categoryLabel: this.itemLabels.category.other,
          quantity: item.quantity,
          equipped: item.equipped,
          durabilityLeft: item.durabilityLeft ?? null,
          note: item.description ?? item.note ?? null,
          href: null,
          isResolved: false,
          modifierNames: [],
        };
      }
      const resolved = reference.resolve(item.ruleCode);
      const spec = this.itemSpecOf(resolved.rule);
      const modifierNames = (item.modifierRuleCodes ?? [])
        .map((id) => reference.resolve(id).name)
        .filter((name) => name.length > 0);

      return {
        id: item.id,
        ruleCode: item.ruleCode,
        name: resolved.name,
        categoryLabel: this.categoryLabelOf(spec),
        quantity: item.quantity,
        equipped: item.equipped,
        durabilityLeft: item.durabilityLeft ?? null,
        note: item.note ?? null,
        href: resolved.href,
        isResolved: resolved.isResolved,
        modifierNames,
      };
    });
  }

  private categoryLabelOf(spec: ItemSpec | null): string {
    if (spec?.weapon) return this.itemLabels.subtype.weapon;
    if (spec?.armor) return this.itemLabels.subtype.armor;
    if (spec?.shield) return this.itemLabels.subtype.shield;

    return this.itemLabels.category[spec?.category ?? 'other'];
  }

  /**
   * Состояния персонажа после объединения повторов одного правила.
   * sum/max — одна запись на правило (объединённое значение), independent —
   * по записи на каждый повтор (каждая Рана со своим кровотечением).
   */
  private buildStates(version: CharacterVersion, reference: CharacterReferenceService): StateEntryOverview[] {
    const grouped = new Map<string, CharacterStateValue[]>();
    for (const entry of version.states) {
      const list = grouped.get(entry.stateRuleCode);
      if (list) list.push(entry);
      else grouped.set(entry.stateRuleCode, [entry]);
    }

    const result: StateEntryOverview[] = [];
    for (const [ruleCode, entries] of grouped) {
      const resolved = reference.resolve(ruleCode);
      const rule = resolved.rule;
      const spec = rule?.type === 'state' ? (rule.spec as StateSpec) : null;

      // Отравление: блок poison на записи. Каждое навешенное отравление — своя строка,
      // имя/иконка могут браться из правила-яда, остальное — из параметров применения.
      if (
        spec?.value_type === 'flag' &&
        entries.some((entry) => stateParametersService.isPoisonState(entry, reference.rules()))
      ) {
        for (const [index, entry] of entries.entries()) {
          if (!stateParametersService.isPoisonState(entry, reference.rules())) continue;
          result.push(this.buildPoisonState(ruleCode, index, entry, resolved, reference, spec));
        }
        continue;
      }

      if (!spec) {
        result.push({
          id: ruleCode,
          ruleCode,
          name: resolved.name,
          iconCode: null,
          valueLabel: null,
          count: entries.length,
          aggregation: 'sum',
          dotLabel: null,
          href: resolved.href ?? '',
          isResolved: resolved.isResolved,
        });
        continue;
      }

      if (spec.aggregation === 'independent') {
        for (const [index, entry] of entries.entries()) {
          result.push({
            id: `${ruleCode}#${index}`,
            ruleCode,
            name: resolved.name,
            iconCode: spec.icon_code ?? null,
            valueLabel: this.stateValueLabel(spec, entry),
            count: 1,
            aggregation: spec.aggregation,
            dotLabel: this.dotLabelOf(spec, reference, entry.parameters),
            ...this.stateExtras(spec, entry.parameters, reference),
            href: resolved.href ?? '',
            isResolved: resolved.isResolved,
          });
        }
        continue;
      }

      result.push({
        id: ruleCode,
        ruleCode,
        name: resolved.name,
        iconCode: spec.icon_code ?? null,
        valueLabel: this.combineStateValue(spec, entries),
        count: entries.length,
        aggregation: spec.aggregation,
        dotLabel: this.dotLabelOf(spec, reference, entries[0]?.parameters),
        ...this.stateExtras(spec, entries[0]?.parameters, reference),
        href: resolved.href ?? '',
        isResolved: resolved.isResolved,
      });
    }

    return result;
  }

  /** Параметры экземпляра для карточки: срок и выбранные коды. */
  private stateExtras(
    spec: StateSpec,
    parameters: Record<string, unknown> | undefined,
    reference: CharacterReferenceService,
  ): { durationLabel: string | null; selectionLabels: string[] } {
    const nameByCode = (code: string): string => reference.ruleByCode(code)?.name ?? code;
    const selections = stateInstanceViewService.selections(spec, parameters, nameByCode, reference.rules());

    return {
      durationLabel: stateInstanceViewService.durationLabel(parameters),
      selectionLabels: selections.map((selection) => selection.label),
    };
  }

  /** Строка отравления: имя/иконка из правила-яда, параметры — из строки. */
  private buildPoisonState(
    stateRuleCode: string,
    index: number,
    state: CharacterStateValue,
    stateResolved: ResolvedReference,
    reference: CharacterReferenceService,
    stateSpec: StateSpec,
  ): StateEntryOverview {
    const poison = stateParametersService.poisonValue(state, reference.rules());
    const isLinked = poison.poisonRuleCode !== null && poison.poisonRuleCode !== undefined;
    const poisonResolved = isLinked ? reference.resolve(poison.poisonRuleCode ?? '') : null;
    const poisonSpec = poisonResolved?.rule?.type === 'poison' ? (poisonResolved.rule.spec as PoisonSpec) : null;

    const damageTypeCode = poison.damage_type_code ?? poisonSpec?.damage_type_code ?? '';
    const strength = poison.strength ?? poisonSpec?.default_strength ?? null;
    const periodicity = poison.periodicity ?? poisonSpec?.default_periodicity;
    const decay = poison.decay ?? poisonSpec?.default_decay;

    return {
      id: `${stateRuleCode}#poison-${index}`,
      ruleCode: poisonResolved?.ruleCode ?? stateRuleCode,
      name: poisonResolved?.name ?? stateResolved.name,
      iconCode: poisonSpec?.icon_code ?? stateSpec.icon_code ?? null,
      valueLabel: strength == null ? null : new DimensionalNumber(strength).toString(),
      count: 1,
      aggregation: 'independent',
      dotLabel: this.poisonDotLabel(damageTypeCode, strength, periodicity, decay, reference),
      href: poisonResolved?.href ?? stateResolved.href ?? '',
      isResolved: poisonResolved ? poisonResolved.isResolved : stateResolved.isResolved,
    };
  }

  /** Профиль отравления одной строкой: «Урон: 3↑ яд 1 типа, каждые 2 хода, затухание 1». */
  private poisonDotLabel(
    damageTypeCode: string,
    strength: DimensionalNumberValue | null,
    periodicity: StatePeriodicity | undefined,
    decay: StateDecay | undefined,
    reference: CharacterReferenceService,
  ): string | null {
    if (strength == null) return null;

    const damageTypeLabel = reference.ruleByCode(damageTypeCode)?.name ?? damageTypeCode;
    const parts = [`Урон: ${new DimensionalNumber(strength).toString()} ${damageTypeLabel.toLowerCase()}`];
    parts.push(this.stateEffects.periodicityLabel(periodicity));
    if (decay)
      parts.push(
        `затухание ${this.stateEffects.decayLabel(decay, (code) => reference.ruleByCode(code)?.name ?? code)}`,
      );

    return parts.join(', ');
  }

  private stateValueLabel(spec: StateSpec, entry: CharacterStateValue): string | null {
    if (spec.value_type === 'flag') return null;
    if (spec.value_type === 'number') return entry.value == null ? null : String(entry.value);
    if (entry.dimensionalValue == null) return null;

    return new DimensionalNumber(entry.dimensionalValue).toString();
  }

  /** Объединённое значение повторов по aggregation (sum/max). */
  private combineStateValue(spec: StateSpec, entries: CharacterStateValue[]): string | null {
    if (spec.value_type === 'flag') return null;
    if (spec.value_type === 'number') {
      const values = entries.map((entry) => entry.value ?? 0);
      const combined =
        spec.aggregation === 'set'
          ? (values[values.length - 1] ?? 0)
          : spec.aggregation === 'max'
            ? Math.max(...values)
            : values.reduce((sum, v) => sum + v, 0);

      return String(combined);
    }

    const values = entries.map((entry) => new DimensionalNumber(entry.dimensionalValue ?? { base: 0, size: 0 }));
    let combined = values[0];
    for (let index = 1; index < values.length; index++) {
      combined =
        spec.aggregation === 'max'
          ? values[index].toNumber() > combined.toNumber()
            ? values[index]
            : combined
          : combined.add(values[index]);
    }

    return new DimensionalNumber(combined.value).toString();
  }

  /** Профиль урона со временем (первый активный DOT-эффект спеки) одной строкой. */
  private dotLabelOf(
    spec: StateSpec,
    reference: CharacterReferenceService,
    parameters?: Record<string, unknown>,
  ): string | null {
    const dot = activeStateEffects(spec, parameters).find(
      (effect): effect is Extract<StateEffect, { type: 'damage_over_time' }> => effect.type === 'damage_over_time',
    );
    if (!dot) return null;

    return this.stateEffects.dotEffectLabel(dot, (code) => reference.ruleByCode(code)?.name ?? code);
  }

  private buildDefense(
    version: CharacterVersion,
    reference: CharacterReferenceService,
    keywords: readonly Keyword[] = [],
    context?: FormulaContext,
  ): DefenseOverview | null {
    const armor: DefenseArmorOverview[] = [];
    const resistances: DefenseLineOverview[] = [];
    let shield: DefenseShieldOverview | null = null;

    // Поддерживаемые заклинания, усиливающие слоты конкретного предмета.
    const runtimeByItem = new Map<string, RuntimeDefenseValue[]>();
    for (const runtime of version.runtimeDefense ?? []) {
      const code = runtime.targetItemCode;
      if (!code) continue;
      const rows = runtimeByItem.get(code) ?? [];
      rows.push(runtime);
      runtimeByItem.set(code, rows);
    }

    // Слоты защиты, которые состояния добавляют предметам.
    const stateSlotsByItem = this.stateDefenseSlots(version, reference);

    for (const item of version.inventory) {
      if (!item.equipped || item.ruleCode === null) continue;
      const rule = reference.ruleByCode(item.ruleCode);
      const spec = this.effectiveSpecOf(item, reference, keywords, version, context);
      if (!spec) continue;
      if (spec.armor) {
        const runtimeRows = item.ruleCode ? (runtimeByItem.get(item.ruleCode) ?? []) : [];
        const runtimeBoost = this.runtimeBoostOf(runtimeRows);
        const lines: DefenseLineOverview[] = [];
        for (const slot of spec.armor.defense_slots) {
          const base = new DimensionalNumber(slot.defense);
          const defense = runtimeBoost === null ? base : base.add(runtimeBoost);
          lines.push({
            kind: 'defense',
            value: defense.toNumber(),
            valueLabel: defense.toString(),
            durability: slot.durability,
            sourceCode: slot.source_code,
            sourceLabel: this.sourceLabelOf(slot.source_code, reference),
            damageTypeLabel: null,
            damageTypeDative: null,
            damageTypeCode: null,
            protectsInternal: slot.protects_internal === true,
          });
        }
        for (const slot of item.ruleCode ? (stateSlotsByItem.get(item.ruleCode) ?? []) : []) {
          const base = new DimensionalNumber({ base: slot.value, size: 0 });
          const defense = runtimeBoost === null ? base : base.add(runtimeBoost);
          lines.push({
            ...slot,
            value: defense.toNumber(),
            valueLabel: defense.toString(),
          });
        }
        for (const slot of spec.armor.resistance_slots) {
          const resistance = new DimensionalNumber(slot.value);
          const damageType = slot.damage_type_code === null ? null : reference.ruleByCode(slot.damage_type_code);
          lines.push({
            kind: 'resistance',
            value: resistance.toNumber(),
            valueLabel: resistance.toString(),
            durability: slot.durability,
            sourceCode: slot.source_code,
            sourceLabel: this.sourceLabelOf(slot.source_code, reference),
            damageTypeLabel: damageType?.name ?? null,
            damageTypeDative:
              slot.damage_type_code === null ? null : (DAMAGE_TYPE_FORMS[slot.damage_type_code]?.dative ?? null),
            damageTypeCode: slot.damage_type_code,
            protectsInternal: slot.protects_internal === true,
          });
        }
        const overview: DefenseArmorOverview = {
          itemRuleCode: item.ruleCode,
          itemName: rule?.name ?? item.ruleCode,
          href: reference.href(item.ruleCode),
          lines,
          ...(runtimeRows.length > 0 ? { runtimeBonuses: this.runtimeBonusesOf(runtimeRows, reference) } : {}),
          tiers: [],
        };
        overview.tiers = this.defenseTiersOf([overview]);
        armor.push(overview);
      }

      if (spec.shield && spec.block_profile && shield === null) {
        shield = {
          itemRuleCode: item.ruleCode,
          itemName: rule?.name ?? item.ruleCode,
          href: reference.href(item.ruleCode),
          defense: new DimensionalNumber(spec.block_profile.defense).toString(),
          efficiency: new DimensionalNumber(spec.block_profile.efficiency).toString(),
          efficiencyValue: spec.block_profile.efficiency,
        };
      }
    }

    // Сопротивления одного источника и типа урона не складываются: в бою остаётся
    // сильнейший бонус и сильнейший штраф. Карточка показывает то же самое, иначе
    // автоматическая и купленная «Сопротивление магии» дают две одинаковые строки.
    const grantedResistances = new Map<string, DefenseLineOverview[]>();
    const addGrantedResistance = (row: DefenseLineOverview): void => {
      // Пустой source в бою не схлопывается: такие слои суммируются.
      if (!row.sourceCode) {
        resistances.push(row);

        return;
      }
      const key = `${row.damageTypeCode ?? ''}|${row.sourceCode}`;
      const bucket = grantedResistances.get(key) ?? [];
      const sign = row.value >= 0 ? 1 : -1;
      const sameSign = bucket.find((entry) => (entry.value >= 0 ? 1 : -1) === sign);
      if (!sameSign) {
        bucket.push(row);
        grantedResistances.set(key, bucket);

        return;
      }
      if (sign > 0 ? row.value > sameSign.value : row.value < sameSign.value) {
        bucket[bucket.indexOf(sameSign)] = row;
      }
    };

    for (const ability of version.abilities) {
      if (ability.level < 1) continue;
      const rule = reference.ruleByCode(ability.ruleCode);
      const spec = rule?.spec;
      if (!spec || typeof spec !== 'object' || !('grants' in spec) || !Array.isArray(spec.grants)) continue;
      for (const levelGrant of spec.grants as { level: number; grants: Grant[] }[]) {
        if (levelGrant.level > ability.level) continue;
        for (const grant of levelGrant.grants) {
          if (grant.type !== 'resistance') continue;
          const value = this.resistanceGrantValue(grant, ability.parameters ?? {});
          if (value === null) continue;
          const damageType = reference.ruleByCode(grant.damage_type_code);
          addGrantedResistance({
            kind: 'resistance',
            value,
            valueLabel: String(value),
            durability: null,
            sourceCode: grant.source_code,
            sourceLabel: rule?.name ?? grant.source_code,
            damageTypeLabel: damageType?.name ?? null,
            damageTypeDative: DAMAGE_TYPE_FORMS[grant.damage_type_code]?.dative ?? null,
            damageTypeCode: grant.damage_type_code,
            protectsInternal: grant.protects_internal === true,
          });
        }
      }
    }
    const raceRule = version.raceRuleCode ? reference.ruleByCode(version.raceRuleCode) : null;
    if (raceRule?.type === 'race') {
      const raceSpec = raceRule.spec as RaceSpec;
      const rulesByCode = new Map(reference.rules().map((rule) => [rule.code, rule]));
      const racialRefs = [
        ...(raceSpec.abilities ?? []),
        ...raceSpecService.collectInheritedAbilities(raceSpec.parent_race_code, rulesByCode),
      ].filter((ref) => ref.automatic);
      for (const ref of racialRefs) {
        const abilityRule = reference.ruleByCode(ref.ability_code);
        const abilitySpec = abilityRule?.spec;
        if (!abilitySpec || typeof abilitySpec !== 'object' || !('grants' in abilitySpec)) continue;
        for (const levelGrant of abilitySpec.grants as { level: number; grants: Grant[] }[]) {
          for (const grant of levelGrant.grants) {
            if (grant.type !== 'resistance') continue;
            const value = this.resistanceGrantValue(grant, ref.parameters ?? {});
            if (value === null) continue;
            const damageType = reference.ruleByCode(grant.damage_type_code);
            addGrantedResistance({
              kind: 'resistance',
              value,
              valueLabel: String(value),
              durability: null,
              sourceCode: grant.source_code,
              sourceLabel: abilityRule?.name ?? grant.source_code,
              damageTypeLabel: damageType?.name ?? null,
              damageTypeDative: DAMAGE_TYPE_FORMS[grant.damage_type_code]?.dative ?? null,
              damageTypeCode: grant.damage_type_code,
              protectsInternal: grant.protects_internal === true,
            });
          }
        }
      }
    }

    // Слои состояний: сопротивления и защита из активных эффектов. Источник слоя —
    // `source_code` эффекта: в бою в его пределах берётся сильнейший бонус.
    for (const state of version.states) {
      const stateRule = reference.ruleByCode(state.stateRuleCode);
      const stateSpec = stateRule?.type === 'state' ? (stateRule.spec as StateSpec) : null;
      if (!stateSpec) continue;
      const units = this.runtimeEffects.stateMagnitude(state, stateSpec);
      for (const effect of activeStateEffects(stateSpec, state.parameters)) {
        if (effect.type !== 'resistance' && effect.type !== 'defense') continue;
        const value =
          effect.per_unit === true
            ? new DimensionalNumber(effect.value).multiply(units)
            : new DimensionalNumber(effect.value);
        if (effect.type === 'resistance') {
          const damageType = reference.ruleByCode(effect.damage_type_code);
          addGrantedResistance({
            kind: 'resistance',
            value: value.toNumber(),
            valueLabel: value.toString(),
            durability: null,
            sourceCode: effect.source_code,
            sourceLabel: this.sourceLabelOf(effect.source_code, reference),
            damageTypeLabel: damageType?.name ?? null,
            damageTypeDative: DAMAGE_TYPE_FORMS[effect.damage_type_code]?.dative ?? null,
            damageTypeCode: effect.damage_type_code,
            protectsInternal: effect.protects_internal === true,
          });
          continue;
        }
        const sourceLabel = this.sourceLabelOf(effect.source_code, reference);
        const overview: DefenseArmorOverview = {
          itemRuleCode: effect.source_code,
          itemName: sourceLabel ?? effect.source_code,
          href: reference.href(effect.source_code),
          lines: [
            {
              kind: 'defense',
              value: value.toNumber(),
              valueLabel: value.toString(),
              durability: effect.durability ?? null,
              sourceCode: effect.source_code,
              sourceLabel,
              damageTypeLabel: null,
              damageTypeDative: null,
              damageTypeCode: null,
              protectsInternal: effect.protects_internal === true,
            },
          ],
          tiers: [],
        };
        overview.tiers = this.defenseTiersOf([overview]);
        armor.push(overview);
      }
    }

    for (const bucket of grantedResistances.values()) {
      resistances.push(...bucket);
    }

    for (const runtime of version.runtimeDefense ?? []) {
      if (runtime.targetItemCode) continue;
      const value = new DimensionalNumber(runtime.value);
      const rule = reference.ruleByCode(runtime.sourceCode);
      const overview: DefenseArmorOverview = {
        itemRuleCode: runtime.sourceCode,
        itemName: rule?.name ?? runtime.sourceCode,
        href: reference.href(runtime.sourceCode),
        lines: [
          {
            kind: 'defense',
            value: value.toNumber(),
            valueLabel: value.toString(),
            durability: null,
            sourceCode: runtime.sourceCode,
            sourceLabel: this.sourceLabelOf(runtime.sourceCode, reference),
            damageTypeLabel: null,
            damageTypeDative: null,
            damageTypeCode: null,
            protectsInternal: false,
          },
        ],
        tiers: [],
      };
      overview.tiers = this.defenseTiersOf([overview]);
      armor.push(overview);
    }

    if (armor.length === 0 && shield === null && resistances.length === 0) return null;

    const tiers = this.defenseTiersOf(armor);

    return {
      armor,
      resistances,
      constantDefense: this.constantDefenseOf(armor),
      tiers,
      shield,
    };
  }

  /**
   * Слоты защиты, которые активные состояния добавляют предметам.
   *
   * Слот адресуется кодом предмета и не становится отдельной плиткой:
   * он попадает в строки брони этого предмета, как `defense_slot` модификатора.
   */
  private stateDefenseSlots(
    version: CharacterVersion,
    reference: CharacterReferenceService,
  ): Map<string, DefenseLineOverview[]> {
    const byItem = new Map<string, DefenseLineOverview[]>();
    for (const state of version.states) {
      const stateRule = reference.ruleByCode(state.stateRuleCode);
      const stateSpec = stateRule?.type === 'state' ? (stateRule.spec as StateSpec) : null;
      if (!stateSpec) continue;
      const units = this.runtimeEffects.stateMagnitude(state, stateSpec);
      for (const effect of activeStateEffects(stateSpec, state.parameters)) {
        if (effect.type !== 'defense_slot') continue;
        const value =
          effect.per_unit === true
            ? new DimensionalNumber(effect.value).multiply(units)
            : new DimensionalNumber(effect.value);
        const rows = byItem.get(effect.target_item_code) ?? [];
        rows.push({
          kind: 'defense',
          value: value.toNumber(),
          valueLabel: value.toString(),
          durability: effect.durability ?? null,
          sourceCode: effect.source_code,
          sourceLabel: this.sourceLabelOf(effect.source_code, reference),
          damageTypeLabel: null,
          damageTypeDative: null,
          damageTypeCode: null,
          protectsInternal: effect.protects_internal === true,
        });
        byItem.set(effect.target_item_code, rows);
      }
    }

    return byItem;
  }

  private resistanceGrantValue(
    grant: Extract<Grant, { type: 'resistance' }>,
    parameters: Record<string, DimensionalNumberValue | number>,
  ): number | null {
    if ('base' in grant.value) {
      return new DimensionalNumber(grant.value).toNumber();
    }
    if (grant.value.type !== 'parameter' || !('per_unit' in grant.value)) return null;
    const parameter = parameters[grant.value.parameter_code];
    if (parameter === undefined) return null;
    const units = typeof parameter === 'number' ? parameter : new DimensionalNumber(parameter).toNumber();

    return units * grant.value.per_unit;
  }

  /**
   * Сумма временных прибавок к слотам защиты предмета.
   *
   * @param RuntimeDefenseValue[] rows Строки `sheet.runtimeDefense` с адресатом.
   *
   * @return DimensionalNumber | null Прибавка или null.
   */
  private runtimeBoostOf(rows: RuntimeDefenseValue[]): DimensionalNumber | null {
    let boost: DimensionalNumber | null = null;
    for (const row of rows) {
      const value = new DimensionalNumber(row.value);
      boost = boost === null ? value : boost.add(value);
    }

    return boost;
  }

  /**
   * Подписи прибавок к слотам защиты предмета.
   *
   * @param RuntimeDefenseValue[] rows Строки `sheet.runtimeDefense` с адресатом.
   * @param CharacterReferenceService reference Ссылки ревизии.
   *
   * @return DefenseRuntimeBonus[] Прибавки.
   */
  private runtimeBonusesOf(rows: RuntimeDefenseValue[], reference: CharacterReferenceService): DefenseRuntimeBonus[] {
    return rows.map((row) => ({
      valueLabel: new DimensionalNumber(row.value).toString(),
      sourceCode: row.sourceCode,
      sourceLabel: this.sourceLabelOf(row.sourceCode, reference) ?? row.sourceCode,
    }));
  }

  /**
   * Ступени защиты по надёжности. Слой с надёжностью N игнорируется, если РУ атаки ≥ N.
   * Ступень threshold — защита слоёв с надёжностью ≥ threshold. Внутри ступени — как
   * constantDefense: по источникам максимум, источники суммируются. Ступени по возрастанию threshold.
   */
  private defenseTiersOf(armor: DefenseArmorOverview[]): DefenseTierOverview[] {
    const thresholds = new Set<number>();
    for (const item of armor) {
      for (const line of item.lines) {
        if (line.kind !== 'defense' || line.durability === null) continue;
        thresholds.add(line.durability);
      }
    }

    return Array.from(thresholds)
      .sort((a, b) => a - b)
      .map((threshold) => ({ threshold, defense: this.defenseValueAt(armor, threshold) }));
  }

  private sourceLabelOf(sourceCode: string | null, reference: CharacterReferenceService): string | null {
    if (sourceCode === null) return null;

    return reference.ruleByCode(sourceCode)?.name ?? null;
  }

  /**
   * Защиты одного источника не суммируются. Без source_code слота источник — предмет доспеха.
   */
  private constantDefenseOf(armor: DefenseArmorOverview[]): number {
    return this.defenseValueAt(armor, 0);
  }

  /** Совокупная защита по слоям с надёжностью ≥ minDurability. */
  private defenseValueAt(armor: DefenseArmorOverview[], minDurability: number): number {
    const entries: { source_code: string | null; delta: number }[] = [];
    for (const item of armor) {
      for (const line of item.lines) {
        if (line.kind !== 'defense') continue;
        if (line.durability !== null && line.durability < minDurability) continue;
        entries.push({ source_code: line.sourceCode ?? item.itemRuleCode, delta: line.value });
      }
    }

    return this.sourceDeltas.netSourceDelta(entries);
  }

  private buildAttacks(
    version: CharacterVersion,
    reference: CharacterReferenceService,
    context: FormulaContext,
    rules: Rule[],
    atDistance?: {
      itemRuleCode: string;
      profileType: 'strike' | 'throw' | 'shoot';
      distanceIpari: number;
      profileIndex?: number;
      actionCharacteristicModifier?: number;
    },
    keywords: readonly Keyword[] = [],
  ): AttackOverview[] {
    const attacks: AttackOverview[] = [];
    const movementStep = movementContextService.resolveMovementStep(version, rules);

    for (const item of version.inventory) {
      if (!item.equipped || item.ruleCode === null) continue;
      const rule = reference.ruleByCode(item.ruleCode);
      const spec = this.effectiveSpecOf(item, reference, keywords, version, context);
      if (!spec?.weapon) continue;

      for (const [profileIndex, profile] of spec.weapon.weapon_profiles.entries()) {
        const distanceIpari =
          atDistance &&
          atDistance.itemRuleCode === item.ruleCode &&
          atDistance.profileType === profile.type &&
          (atDistance.profileIndex === undefined || atDistance.profileIndex === profileIndex)
            ? atDistance.distanceIpari
            : null;
        const occupyHands = this.hands.actionOccupy(item, spec, profile.extra_hands ?? 0);
        const copies = this.hands.attackInstanceCount(item, profile.type, version.inventory, rules);
        for (let instanceIndex = 0; instanceIndex < copies; instanceIndex += 1) {
          try {
            attacks.push(
              this.buildAttack(
                item.ruleCode,
                copies > 1 ? `${rule?.name ?? item.ruleCode} ${instanceIndex + 1}` : (rule?.name ?? item.ruleCode),
                profile,
                reference,
                this.withGripStrength(context, this.hands.gripBonus(occupyHands)),
                distanceIpari,
                profileIndex,
                atDistance?.actionCharacteristicModifier ?? 0,
                item.id,
                copies > 1 ? instanceIndex : undefined,
                movementStep,
              ),
            );
          } catch {
            // PHP-лист без закупок/materialize: формула удара не должна ронять обзор чата.
            continue;
          }
        }
      }
    }

    return attacks;
  }

  private buildAttack(
    itemRuleCode: string,
    itemName: string,
    profile: WeaponProfile,
    reference: CharacterReferenceService,
    context: FormulaContext,
    distanceIpari: number | null = null,
    profileIndex?: number,
    actionCharacteristicModifier = 0,
    inventoryItemId?: number,
    instanceIndex?: number,
    movementStep: DimensionalNumberValue = { base: 1, size: 0 },
  ): AttackOverview {
    const zeroCtx = this.weaponAttackRange.profileFormulaContext(
      profile,
      context,
      this.formula,
      0,
      actionCharacteristicModifier,
    );
    const minDistanceValue = this.weaponAttackRange.resolveDistanceValue(
      profile.distance.min,
      zeroCtx,
      this.formula,
      movementStep,
    );
    const rangeValue =
      profile.distance.max === null
        ? null
        : this.weaponAttackRange.resolveDistanceValue(profile.distance.max, zeroCtx, this.formula, movementStep);
    const minDistance = new DimensionalNumber(minDistanceValue).toNumber();
    const range = rangeValue === null ? null : new DimensionalNumber(rangeValue).toNumber();
    const reach = range ?? minDistance;
    const falloff =
      profile.falloff === undefined || profile.falloff === null
        ? DEFAULT_FALLOFF
        : this.weaponAttackRange.resolveDistanceValue(profile.falloff, zeroCtx, this.formula, movementStep);
    const ranged = profile.type === 'throw' || profile.type === 'shoot';
    const penalty =
      ranged && distanceIpari != null
        ? this.weaponAttackRange.actionStrengthSizePenalty(distanceIpari, rangeValue ?? minDistanceValue, falloff)
        : 0;
    const evalCtx = penalty
      ? this.weaponAttackRange.profileFormulaContext(
          profile,
          context,
          this.formula,
          penalty,
          actionCharacteristicModifier,
        )
      : zeroCtx;
    const accuracy = profile.accuracy;
    const damageValue = this.formula.evaluateDimensional(profile.damage.formula, evalCtx);
    const damage = new DimensionalNumber(damageValue).toString();
    const penetrationValue = this.formula.evaluateDimensional(profile.penetration, evalCtx);
    const penetration = new DimensionalNumber(penetrationValue).toString();
    const forms = profile.damage.damage_type_code === null ? null : DAMAGE_TYPE_FORMS[profile.damage.damage_type_code];

    return {
      itemRuleCode,
      itemName,
      itemHref: reference.href(itemRuleCode),
      profileType: profile.type,
      profileIndex,
      profileTypeLabel: WEAPON_PROFILE_LABELS[profile.type],
      distanceLabel:
        rangeValue === null || new DimensionalNumber(rangeValue).compare(new DimensionalNumber(minDistanceValue)) === 0
          ? new DimensionalNumber(minDistanceValue).toString()
          : `${new DimensionalNumber(minDistanceValue).toString()} - ${new DimensionalNumber(rangeValue).toString()}`,
      minDistance,
      reach,
      distanceMinValue: minDistanceValue,
      distanceMaxValue: rangeValue,
      reachValue: rangeValue ?? minDistanceValue,
      falloff,
      accuracyLabel: `${new DimensionalNumber(accuracy).toString()} точность`,
      accuracy,
      damageLabel: forms === null ? damage : `${damage} ${forms.genitive}`,
      penetrationLabel: `${penetration} пробития`,
      damageFormula: formulaLabel(profile.damage.formula, (code) => reference.ruleByCode(code)?.name ?? null, true),
      penetrationFormula: formulaLabel(profile.penetration, (code) => reference.ruleByCode(code)?.name ?? null, true),
      isResolved: true,
      damageTypeCode: profile.damage.damage_type_code,
      damage: damageValue,
      penetration: penetrationValue,
      dodgeBenefit: profile.dodge_benefit,
      ammunition: profile.ammunition,
      inventoryItemId,
      instanceIndex,
    };
  }
  private effectiveSpecOf(
    item: InventoryItem,
    reference: CharacterReferenceService,
    keywords: readonly Keyword[] = [],
    version?: CharacterVersion,
    context?: FormulaContext,
  ): ItemSpec | null {
    if (item.ruleCode === null) return null;
    const rule = reference.ruleByCode(item.ruleCode);
    const spec = this.itemSpecOf(rule);
    if (!rule || !spec) return null;
    const granted =
      version === undefined
        ? []
        : grantedItemService.modifierCodes(
            { abilities: version.abilities, raceRuleCode: version.raceRuleCode },
            item.ruleCode,
            reference.rules(),
          );
    const modifiers = [...(item.modifierRuleCodes ?? []), ...granted]
      .map((id) => reference.ruleByCode(id))
      .filter((entry): entry is Rule => entry !== null);
    const itemContext = this.itemFormulaContext(context, this.itemManaOf(version, item));

    return this.itemModifiers.applyStack(spec, modifiers, this.itemModifiers.keywordCodes(rule, keywords), {
      evaluateDimensional: (formula) => this.safeItemDimensional(formula, itemContext),
      evaluateScalar: (formula) => this.safeItemScalar(formula, itemContext),
    }).spec;
  }

  /**
   * Контекст формул предмета: живые характеристики и уровни способностей листа плюс мана строки.
   * Характеристики берутся из уже посчитанного `prepared`, а не из модифицируемых предметов.
   */
  private itemFormulaContext(context: FormulaContext | undefined, itemMana: number): FormulaContext {
    return {
      characteristicValues: context?.characteristicValues ?? new Map(),
      abilityLevels: context?.abilityLevels ?? new Map(),
      itemMana,
    };
  }

  /**
   * Формула слоя защиты/скалярной дельты предмета не должна ронять обзор:
   * без характеристики (PHP-лист, урезанный контекст) число деградирует до 0.
   */
  private safeItemDimensional(formula: DimensionalFormula, context: FormulaContext): DimensionalNumberValue {
    try {
      return this.formula.evaluateDimensional(formula, context);
    } catch {
      return { base: 0, size: 0 };
    }
  }

  private safeItemScalar(formula: ScalarFormula, context: FormulaContext): number {
    try {
      return this.formula.evaluateScalar(formula, context);
    } catch {
      return 0;
    }
  }

  /**
   * Текущая мана строки `sheet.items` для предмета; нет строки — 0.
   */
  private itemManaOf(version: CharacterVersion | undefined, item: InventoryItem): number {
    const row = version?.items?.find((entry) => entry.inventoryId === item.id);

    return row?.mana ?? 0;
  }

  private itemSpecOf(rule: Rule | null): ItemSpec | null {
    if (!rule) return null;

    return this.isItemSpec(rule.spec) ? rule.spec : null;
  }

  private characteristicSpecOf(rule: Rule | null): CharacteristicSpec | null {
    if (!rule) return null;

    return this.isCharacteristicSpec(rule.spec) ? rule.spec : null;
  }

  private abilitySpecOf(rule: Rule | null): AbilitySpec | null {
    if (rule?.type !== 'ability') return null;

    return rule.spec as AbilitySpec;
  }

  private isItemSpec(spec: RuleSpec | undefined): spec is ItemSpec {
    return spec !== undefined && 'category' in spec;
  }

  private isCharacteristicSpec(spec: RuleSpec | undefined): spec is CharacteristicSpec {
    return spec !== undefined && 'type' in spec && spec.type === 'characteristic';
  }

  private withGripStrength(context: FormulaContext, grip: number): FormulaContext {
    if (!grip) return context;
    const strength = context.characteristicValues.get(CHARACTERISTIC_STRENGTH_CODE);
    if (!strength) return context;
    const characteristicValues = new Map(context.characteristicValues);
    characteristicValues.set(
      CHARACTERISTIC_STRENGTH_CODE,
      new DimensionalNumber(strength).modify(grip, CHARACTERISTIC_BASE_RANGE).value,
    );

    return { ...context, characteristicValues };
  }
}
