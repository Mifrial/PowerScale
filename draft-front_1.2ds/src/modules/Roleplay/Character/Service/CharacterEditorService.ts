import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import type { CharacterEditorModel } from '@/modules/Roleplay/Character/Dto/Editor/CharacterEditorModel';
import type { CharacterSnapshot } from '@/modules/Roleplay/Character/Dto/Editor/CharacterSnapshot';
import type { EditorAbility } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbility';
import type { EditorAbilityGroup } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityGroup';
import type { EditorAbilityLevel } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityLevel';
import type {
  EditorAbilityParameter,
  EditorParameterStep,
} from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityParameter';
import type { EditorAbilityZone } from '@/modules/Roleplay/Character/Dto/Editor/EditorAbilityZone';
import type { EditorBudget } from '@/modules/Roleplay/Character/Dto/Editor/EditorBudget';
import type { EditorBudgets } from '@/modules/Roleplay/Character/Dto/Editor/EditorBudgets';
import type { EditorExtraBudget } from '@/modules/Roleplay/Character/Dto/Editor/EditorExtraBudget';
import type { EditorCharacteristic } from '@/modules/Roleplay/Character/Dto/Editor/EditorCharacteristic';
import type { EditorRace } from '@/modules/Roleplay/Character/Dto/Editor/EditorRace';
import type { CharacteristicModifier } from '@/modules/Roleplay/Character/Dto/CharacteristicModifier';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { AbilityCost } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityCost';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { DamageTypeSpec } from '@/modules/Roleplay/Rule/Dto/Damage/DamageTypeSpec';
import { DAMAGE_GROUP_LABELS } from '@/modules/Roleplay/Rule/Constant/DAMAGE_GROUP_LABELS';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { CharacteristicSpec } from '@/modules/Roleplay/Rule/Dto/CharacteristicSpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { CharacterSenseValue } from '@/modules/Roleplay/Character/Dto/CharacterSenseValue';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { ResourceLimitBonus } from '@/modules/Roleplay/Character/Dto/ResourceLimitBonus';
import type { EditorPersonality } from '@/modules/Roleplay/Character/Dto/Editor/EditorPersonality';
import type { EditorAgeEffect } from '@/modules/Roleplay/Character/Dto/Editor/EditorAgeEffect';
import type { Age } from '@/modules/Roleplay/Rule/Dto/Age/Age';
import type { AgeSpec } from '@/modules/Roleplay/Rule/Dto/Age/AgeSpec';
import type { AgeRange } from '@/modules/Roleplay/Rule/Dto/Race/AgeRange';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import type { SenseSpec } from '@/modules/Roleplay/Rule/Dto/SenseSpec';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';
import type { LightingLevel } from '@/modules/Roleplay/Rule/Enum/LightingLevel';
import { SENSE_STATUS_RANK } from '@/modules/Roleplay/Rule/Constant/Sense/SENSE_STATUS_RANK';
import { LIGHTING_LEVEL_RANK } from '@/modules/Roleplay/Rule/Constant/Lighting/LIGHTING_LEVEL_RANK';
import {
  itemModifierService,
  aggregateSourceDeltasService,
  checkResolutionService,
  derivedCharacteristicService,
  RaceSpecService,
  languageRelatednessService,
  scriptLiteracyService,
} from '@/modules/Roleplay/Rule/init';
import {} from '@/modules/Roleplay/Rule/Constant/State/STATE_CODES';
import { DOMAIN_REF_RULE_TYPES } from '@/modules/Roleplay/Rule/Constant/Ability/DOMAIN_REF_RULE_TYPES';
import { DOMAIN_STATIC_OPTIONS } from '@/modules/Roleplay/Rule/Constant/Ability/DOMAIN_STATIC_OPTIONS';
import { CONCENTRATION_ABILITY_CODE } from '@/modules/Roleplay/Rule/Constant/Ability/CONCENTRATION_ABILITY_CODE';
import { CharacteristicNumber } from '@/modules/Roleplay/Rule/Value/CharacteristicNumber';
import { mechanicEngine, PURCHASE_SURCHARGE_EVENT } from '@/modules/Roleplay/Mechanic/init';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { formulaLabel } from '@/modules/Roleplay/Character/Utils/formulaLabel';
import { CharacterReferenceService } from '@/modules/Roleplay/Character/Service/CharacterReferenceService';
import { characterHeightService } from '@/modules/Roleplay/Character/Service/CharacterHeightService';
import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import { RequirementEvaluator } from '@/modules/Roleplay/Character/Service/RequirementEvaluator';
import type { ParsedDerivedFormula } from '@/modules/Roleplay/Rule/Dto/ParsedDerivedFormula';
import { racialInnateGearService } from '@/modules/Roleplay/Character/Service/Instance/racialInnateGearService';
import { grantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import { weaponProficiencyService } from '@/modules/Roleplay/Character/Service/Instance/weaponProficiencyService';
import { magicPathStudyCostService } from '@/modules/Roleplay/Character/Service/Instance/magicPathStudyCostService';
import { magicStudyUnlockService } from '@/modules/Roleplay/Character/Service/Instance/magicStudyUnlockService';
import { keywordExperienceService } from '@/modules/Roleplay/Character/Service/Instance/keywordExperienceService';
import { spellSourcePowerService } from '@/modules/Roleplay/Character/Service/Instance/spellSourcePowerService';
import { knowledgeInstanceService } from '@/modules/Roleplay/Character/Service/Instance/knowledgeInstanceService';
import { nativeLanguageService } from '@/modules/Roleplay/Character/Service/Instance/nativeLanguageService';
import { skillStudyUnlockService } from '@/modules/Roleplay/Character/Service/Instance/skillStudyUnlockService';
import { purchaseDiscountService } from '@/modules/Roleplay/Character/Service/Instance/purchaseDiscountService';
import type { PurchaseDiscountGrant } from '@/modules/Roleplay/Character/Service/PurchaseDiscountService';
import type { MagicStudyLearned } from '@/modules/Roleplay/Character/Dto/Editor/MagicStudyLearned';
import type { MechanicState } from '@/modules/Roleplay/Mechanic/Dto/MechanicState';
import type { CharacterMechanicContext } from '@/modules/Roleplay/Mechanic/Dto/CharacterMechanicContext';
import type { MechanicBinding } from '@/modules/Roleplay/Mechanic/Dto/MechanicBinding';
import { MechanicBindingList } from '@/modules/Roleplay/Mechanic/Dto/MechanicBindingList';

interface PurchaseExtensionInfo {
  abilityCode: string;
  parameterCode: string;
  zoneCode: string;
  /** Предел уровней продления; отсутствует — потолок из карточки правила. */
  extraLevels?: number;
  perUnit: number;
  ruleCode: string;
}

type PurchaseExtensionMap = Map<string, PurchaseExtensionInfo>;

interface BudgetComputation {
  budgets: EditorBudgets;
  /** ruleCode → zoneCode → фактически списанная сумма (для model abilities и доплаты). */
  spentByAbility: Map<string, Record<string, number>>;
  extensions: PurchaseExtensionMap;
}

/**
 * Расчётное ядро редактора персонажа: из выборов (CharacterBuild) и правил ревизии строит
 * view-model (характеристики, бюджеты, доступность способностей) и выводит CharacterVersion
 * для сохранения. Фронт — активные расчёты; бэк при сохранении только валидирует (ТР §7).
 */
export class CharacterEditorService {
  constructor(
    private readonly formula: FormulaEvaluationService = new FormulaEvaluationService(),
    private readonly raceSpecService = new RaceSpecService(),
    private readonly racialInnateGear = racialInnateGearService,
    private readonly derivedCharacteristics = derivedCharacteristicService,
    private readonly mechanics = mechanicEngine,
    private readonly itemModifiers = itemModifierService,
    private readonly checkResolution = checkResolutionService,
    private readonly weaponProficiency = weaponProficiencyService,
    private readonly magicPathStudyCost = magicPathStudyCostService,
    private readonly magicStudyUnlock = magicStudyUnlockService,
    private readonly keywordExperience = keywordExperienceService,
    private readonly knowledge = knowledgeInstanceService,
    private readonly nativeLanguage = nativeLanguageService,
    private readonly skillStudyUnlock = skillStudyUnlockService,
    private readonly sourceDeltas = aggregateSourceDeltasService,
    private readonly grantedItems = grantedItemService,
    private readonly purchaseDiscount = purchaseDiscountService,
  ) {}

  /** Активный грант purchase_extension, ключ — ability|parameter|zone|source. */
  private purchaseExtensionsOf(build: CharacterBuild, reference: CharacterReferenceService): PurchaseExtensionMap {
    const result: PurchaseExtensionMap = new Map();
    this.forEachActiveGrant(build, reference, (grant, rule) => {
      if (grant.type !== 'purchase_extension') return;
      result.set(`${grant.ability_code}|${grant.parameter_code}|${grant.zone_code}|${rule.code}`, {
        abilityCode: grant.ability_code,
        parameterCode: grant.parameter_code,
        zoneCode: grant.zone_code,
        extraLevels: grant.extra_levels,
        perUnit: grant.per_unit,
        ruleCode: rule.code,
      });
    });

    return result;
  }

  /** Активные гранты скидки на покупку (выбранные и автоматические расовые способности). */
  private purchaseDiscountsOf(build: CharacterBuild, reference: CharacterReferenceService): PurchaseDiscountGrant[] {
    const result: PurchaseDiscountGrant[] = [];
    this.forEachActiveGrant(build, reference, (grant) => {
      if (grant.type === 'purchase_discount') result.push(grant);
    });

    return result;
  }

  /** Проверяет, совпадают ли выборы по всем полям, влияющим на модель листа. */
  isSameMechanicsBuild(build: CharacterBuild, other: CharacterBuild): boolean {
    // Текст и внешность на модель листа не влияют: пересчёт после каждого клика
    // по цвету манекена занимал секунды.
    const textKeys: ReadonlySet<keyof CharacterBuild> = new Set([
      'name',
      'shortDescription',
      'fullDescription',
      'appearance',
    ]);
    const keys = new Set([...Object.keys(build), ...Object.keys(other)] as (keyof CharacterBuild)[]);
    for (const key of keys) {
      if (textKeys.has(key)) continue;
      if (!Object.is(build[key], other[key])) return false;
    }

    return true;
  }

  build(
    build: CharacterBuild,
    rules: Rule[],
    config: CharacterCreationConfig,
    keywords: Keyword[] = [],
    mechanics: Mechanic[] = [],
  ): CharacterEditorModel {
    const reference = new CharacterReferenceService(rules, build.spaceCode, build.rulesRevision);
    const geared = this.racialInnateGear.applyRacialInnateGear(build, rules);
    const granted = this.grantedItems.apply(
      { ...build, abilities: geared.abilities, inventory: geared.inventory },
      rules,
    );
    const synced = this.nativeLanguage.syncNativeSpeech(
      { ...build, abilities: granted.abilities, inventory: granted.inventory },
      rules,
    );
    const race = this.buildRace(synced, reference);
    const senses = this.buildSenses(synced, reference);
    const characteristics = this.buildCharacteristics(synced, reference, senses, keywords);
    const resources = this.buildResources(synced, reference, characteristics, keywords);
    const computed = this.buildBudgets(synced, config, race, reference, keywords, mechanics);
    const abilities = this.buildAbilities(
      synced,
      race,
      characteristics,
      resources,
      reference,
      keywords,
      rules,
      computed.spentByAbility,
      computed.extensions,
    );

    return {
      race,
      characteristics,
      senses,
      resources,
      abilities,
      groups: this.buildGroups(rules, abilities),
      budgets: computed.budgets,
      personality: this.buildPersonality(synced, reference, keywords),
    };
  }

  /** Выводит версию для сохранения из выборов: точки и характеристики считаются, остальное сохраняется. */
  toVersion(
    build: CharacterBuild,
    rules: Rule[],
    config: CharacterCreationConfig,
    keywords: Keyword[] = [],
    mechanics: Mechanic[] = [],
  ): CharacterVersion {
    const geared = this.racialInnateGear.applyRacialInnateGear(build, rules);
    const granted = this.grantedItems.apply(
      { ...build, abilities: geared.abilities, inventory: geared.inventory },
      rules,
    );
    const synced = this.nativeLanguage.syncNativeSpeech(
      { ...build, abilities: granted.abilities, inventory: granted.inventory },
      rules,
    );
    const reference = new CharacterReferenceService(rules, build.spaceCode, build.rulesRevision);
    const race = this.buildRace(synced, reference);
    const senses = this.buildSenses(synced, reference);
    const characteristics = this.buildCharacteristics(synced, reference, senses, keywords);
    const resources = this.buildResources(synced, reference, characteristics, keywords);
    const { budgets } = this.buildBudgets(synced, config, race, reference, keywords, mechanics);

    return {
      name: synced.name,
      shortDescription: synced.shortDescription,
      fullDescription: synced.fullDescription,
      spaceCode: synced.spaceCode,
      rulesRevision: synced.rulesRevision,
      raceRuleCode: synced.raceRuleCode,
      characteristics: characteristics.map((value) => ({
        ruleCode: value.code,
        base: value.base,
        modifiers: value.modifiers,
      })),
      resources,
      abilities: this.withAutomaticAbilities(
        synced.abilities,
        rules,
        this.racialAutomaticCodes(synced, reference, rules),
      ),
      points: {
        osSpent: budgets.os.spent,
        olSpent: budgets.ol.spent,
        olTotal: budgets.ol.total ?? synced.olTotal,
        orSpent: budgets.or.spent,
        orTotal: config.orTotal,
      },
      money: synced.money,
      ageYears: synced.ageYears,
      height: characterHeightService.resolve(rules, synced.raceRuleCode, synced.height),
      inventory: synced.inventory,
      states: synced.states,
      senses: senses.map((value) => ({
        ruleCode: value.ruleCode,
        value: value.value,
        modifiers: value.modifiers,
        status: value.status,
        radius: value.radius,
        treatAsGoodDownTo: value.treatAsGoodDownTo,
      })),
      budgets: { osTotal: config.osTotal, moneyBudget: config.moneyBudget },
      ethnicityCode: synced.ethnicityCode ?? null,
      ethnicityText: synced.ethnicityText ?? null,
      nativeLanguageCode: synced.nativeLanguageCode ?? null,
      nativeLanguageText: synced.nativeLanguageText ?? null,
    };
  }

  private withAutomaticAbilities(
    abilities: CharacterVersion['abilities'],
    rules: Rule[],
    racialAutomaticCodes: ReadonlySet<string> = new Set(),
  ): CharacterVersion['abilities'] {
    const result = [...abilities];
    const existingRuleIds = new Set(result.map((ability) => ability.ruleCode));

    for (const rule of rules) {
      if (rule.type !== 'ability' || existingRuleIds.has(rule.code)) continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      const isAutomaticZone = Object.values(spec.zones ?? {}).find((cost) => cost?.kind === 'automatic') !== undefined;
      const isRacialAutomatic =
        racialAutomaticCodes.has(rule.code) &&
        (spec.type === 'action' || spec.type === 'process' || spec.type === 'spell');
      if (!isAutomaticZone && !isRacialAutomatic) continue;
      result.push({ ruleCode: rule.code, level: 1 });
      existingRuleIds.add(rule.code);
    }

    return result;
  }

  private buildRace(build: CharacterBuild, reference: CharacterReferenceService): EditorRace {
    if (build.raceRuleCode === null) return { ruleCode: null, name: null, costOs: 0, height: null };

    const rule = reference.ruleByCode(build.raceRuleCode);
    const spec = rule?.type === 'race' ? (rule.spec as RaceSpec | undefined) : undefined;
    const height = characterHeightService.range(reference.rules(), build.raceRuleCode);

    return {
      ruleCode: rule?.code ?? null,
      name: rule?.name ?? null,
      costOs: spec?.cost_os ?? 0,
      height: rule === null ? null : height,
    };
  }

  private buildCharacteristics(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    senses: CharacterSenseValue[] = [],
    keywords: Keyword[] = [],
  ): EditorCharacteristic[] {
    // Производные характеристики (type 'characteristic' с формулой): их базы — из формулы,
    // своего значения у производной нет (модификаторы к ней применяются к базам).
    const derivedFormulas = new Map<string, ParsedDerivedFormula>();
    for (const rule of reference.rules()) {
      if (rule.type !== 'characteristic') continue;
      const formula = (rule.spec as { formula?: string | null } | undefined)?.formula;
      if (!formula) continue;
      const parsed = this.derivedCharacteristics.parseDerivedFormula(formula);
      if (parsed) derivedFormulas.set(rule.code, parsed);
    }

    // Агрегаты характеристик (Духовность): база плюс вклады других характеристик.
    const aggregates = new Map<string, NonNullable<CharacteristicSpec['aggregate']>>();
    for (const rule of reference.rules()) {
      if (rule.type !== 'characteristic') continue;
      const aggregate = (rule.spec as CharacteristicSpec | undefined)?.aggregate;
      if (aggregate) aggregates.set(rule.code, aggregate);
    }

    // 1) Базы из расы (fixed — фикс.; purchased — минимум или закупленный уровень).
    const bases = new Map<string, DimensionalNumberValue>();
    const ruleCodes = new Map<string, string>();
    this.applyRaceCharacteristics(build, reference, bases, ruleCodes);

    // 2) Дары «characteristic» (дать характеристику) задают базу и переопределяют расовую
    //    fixed-базу той же характеристики (напр. «Врождённая Магия X» поверх «Магия 4↓» у Ахтара).
    this.forEachActiveGrant(build, reference, (grant) => {
      if (grant.type !== 'characteristic') return;
      ruleCodes.set(grant.characteristic_code, this.ruleIdOfCode(reference, grant.characteristic_code));
      bases.set(grant.characteristic_code, grant.value);
    });

    // 2.1) Автоматические характеристики (спека automatic, «Автоматическое получение»): база по
    //      умолчанию 3 средних (или значение из спеки), если раса (fixed/купленная база) или дар
    //      не задали свою. Приоритет у расы/дара — инъекция только заполняет отсутствующие.
    for (const rule of reference.rules()) {
      if (rule.type !== 'characteristic') continue;
      const spec = rule.spec as { automatic?: boolean | { value: DimensionalNumberValue } } | undefined;
      const automatic = spec?.automatic;
      if (!automatic) continue;
      if (bases.has(rule.code)) continue;
      const autoValue = typeof automatic === 'object' ? automatic.value : { base: 3, size: 0 };
      bases.set(rule.code, autoValue);
      ruleCodes.set(rule.code, rule.code);
    }

    // 3) Модификаторы «characteristic_modify»: агрегация по роли источника (макс+ и мин− в роли).
    //    Модификатор к производной применяется к её базам (attention+reaction / memory+reasoning).
    const deltas = new Map<string, { role: string | null; sourceRuleCode: string | null; delta: number }[]>();
    // Условные модификаторы (scope): в значение не входят, показываются в попапе как «условно: …».
    const scoped = new Map<
      string,
      { role: string | null; sourceRuleCode: string | null; delta: number; scope: string }[]
    >();
    this.forEachActiveGrant(build, reference, (grant, _rule, parameterSource) => {
      if (grant.type !== 'characteristic_modify') return;
      const delta = this.formula.evaluate(
        grant.amount,
        this.grantFormulaContext(build, bases, reference, keywords, parameterSource),
      );
      const source = grant.source_code === null ? null : reference.ruleByCode(grant.source_code);
      const entry = {
        role: source === null ? null : this.sourceRoleOf(source.type),
        sourceRuleCode: source?.code ?? null,
        delta,
      };
      const targets = derivedFormulas.get(grant.characteristic_code)?.codes ?? [grant.characteristic_code];
      const scope = this.grantScope(grant, reference);
      if (scope !== null) {
        for (const target of targets) {
          const list = scoped.get(target);
          const scopedEntry = { ...entry, scope };
          if (list) list.push(scopedEntry);
          else scoped.set(target, [scopedEntry]);
        }

        return;
      }
      for (const target of targets) {
        const list = deltas.get(target);
        if (list) list.push(entry);
        else deltas.set(target, [entry]);
      }
    });

    // 3.2) Дары способностей с вычисляемым уровнем (агрегаты «Развитие X» D108, производные D109
    //      «Навыки боя»): уровень вычисляется по взятым методам/опыту (см. derivedAbilityLevels),
    //      грант «+уровень к характеристике» применяется как у выбранной способности. Способности
    //      нет в build.abilities — обрабатываем правила напрямую.
    this.forEachAggregateGrant(build, reference, keywords, (grant) => {
      if (grant.type !== 'characteristic_modify') return;
      const delta = this.formula.evaluate(grant.amount, this.formulaContext(build, bases, reference, keywords));
      const source = grant.source_code === null ? null : reference.ruleByCode(grant.source_code);
      const entry = {
        role: source === null ? null : this.sourceRoleOf(source.type),
        sourceRuleCode: source?.code ?? null,
        delta,
      };
      const targets = derivedFormulas.get(grant.characteristic_code)?.codes ?? [grant.characteristic_code];
      const scope = this.grantScope(grant, reference);
      if (scope !== null) {
        for (const target of targets) {
          const list = scoped.get(target);
          const scopedEntry = { ...entry, scope };
          if (list) list.push(scopedEntry);
          else scoped.set(target, [scopedEntry]);
        }

        return;
      }
      for (const target of targets) {
        const list = deltas.get(target);
        if (list) list.push(entry);
        else deltas.set(target, [entry]);
      }
    });

    // 3.1) Эффекты возрастной ступени — real-модификаторы «от возраста», применяются live.
    //      Условные эффекты (scope) в значение не входят — копятся отдельно для попапа.
    const ageContext = this.ageContextOf(build, reference);
    if (ageContext) {
      for (const effect of ageContext.age.effects ?? []) {
        const targets = derivedFormulas.get(effect.characteristic_code)?.codes ?? [effect.characteristic_code];
        for (const target of targets) {
          if (effect.scope) {
            const list = scoped.get(target);
            if (list)
              list.push({
                role: 'от возраста',
                sourceRuleCode: ageContext.ageRule.code,
                delta: effect.delta,
                scope: effect.scope,
              });
            else
              scoped.set(target, [
                {
                  role: 'от возраста',
                  sourceRuleCode: ageContext.ageRule.code,
                  delta: effect.delta,
                  scope: effect.scope,
                },
              ]);
          } else {
            const list = deltas.get(target);
            const entry = { role: 'от возраста', sourceRuleCode: ageContext.ageRule.code, delta: effect.delta };
            if (list) list.push(entry);
            else deltas.set(target, [entry]);
          }
        }
      }
    }

    // 3.3) Экипированное снаряжение и врождённые предметы: гранты предмета.
    const itemSources = new Map<string, number>();
    for (const item of build.inventory) {
      const itemSpec = this.effectiveEquippedSpec(item, reference, keywords, build);
      if (!itemSpec || item.ruleCode === null) continue;
      for (const grant of itemSpec.grants ?? []) {
        if (grant.type === 'characteristic_parameter') {
          const value = item.parameters?.[grant.parameter_code];
          if (!value) continue;
          const number = { base: value.base * grant.per_unit, size: value.size };
          const current = bases.get(grant.characteristic_code);
          if (!current || CharacteristicNumber.from(current).modifyDiffTo(CharacteristicNumber.from(number)) < 0) {
            bases.set(grant.characteristic_code, number);
            ruleCodes.set(grant.characteristic_code, item.ruleCode);
            itemSources.set(grant.characteristic_code, item.id);
          }
          continue;
        }
        if (grant.type !== 'characteristic_modify') continue;
        const delta = this.formula.evaluate(grant.amount, this.formulaContext(build, bases, reference, keywords));
        const entry = { role: 'от предмета', sourceRuleCode: item.ruleCode, delta };
        const list = deltas.get(grant.characteristic_code);
        if (list) list.push(entry);
        else deltas.set(grant.characteristic_code, [entry]);
      }
    }

    // 3.3.1) Бонус `spell_source_power` к мощи источника: тот же вклад, что
    //      сервер складывает в sheet.sourcePowers. Применяется к лучшему экземпляру.
    if (itemSources.size > 0) {
      const levels = new Map<string, number>();
      for (const ability of build.abilities) {
        if (ability.level < 1) continue;
        levels.set(ability.ruleCode, Math.max(levels.get(ability.ruleCode) ?? 0, ability.level));
      }
      for (const [code, level] of this.derivedAbilityLevels(build, reference, keywords)) {
        if (level > 0) levels.set(code, Math.max(levels.get(code) ?? 0, level));
      }
      for (const [code, itemId] of itemSources) {
        const contributions = spellSourcePowerService.contributions({
          rules: reference.rules(),
          keywords,
          abilities: build.abilities,
          levels,
          characteristicValues: bases,
          inventory: build.inventory,
          sourceKey: `inventory:${itemId}`,
        });
        for (const [sourceCode, delta] of Object.entries(contributions)) {
          if (delta === 0) continue;
          const entry = { role: 'от способности', sourceRuleCode: sourceCode, delta };
          const list = deltas.get(code);
          if (list) list.push(entry);
          else deltas.set(code, [entry]);
        }
      }
    }

    // 3.4) base_from: база характеристики = база другой + её модификаторы с указанными источниками.
    //      Пример — «Вес»: база = база Силы с врождёнными модификаторами (source 'innate').
    for (const rule of reference.rules()) {
      if (rule.type !== 'characteristic') continue;
      const spec = rule.spec as CharacteristicSpec | undefined;
      const baseFrom = spec?.base_from;
      if (!baseFrom) continue;
      const donorBase = bases.get(baseFrom.characteristic_code);
      if (!donorBase) continue;
      const sourceRuleIds = new Set(baseFrom.source_codes.map((code) => this.ruleIdOfCode(reference, code)));
      const sourceEntries = (deltas.get(baseFrom.characteristic_code) ?? []).filter(
        (entry) => entry.sourceRuleCode !== null && sourceRuleIds.has(entry.sourceRuleCode),
      );
      const delta = this.aggregateModifiers(baseFrom.characteristic_code, sourceEntries).reduce(
        (sum, modifier) => sum + modifier.delta,
        0,
      );
      bases.set(rule.code, CharacteristicNumber.from(donorBase).modifyWith(delta).value);
      ruleCodes.set(rule.code, rule.code);
    }

    // 4) Чувства: наибольшее значение среди чувств применяется как модификатор к Внимательности.
    const bestSense = senses.reduce<CharacterSenseValue | null>((best, sense) => {
      if (sense.status === 'absent') return best;

      return best === null || sense.value > best.value ? sense : best;
    }, null);
    if (bestSense !== null && bestSense.value !== 0) {
      const attention = deltas.get('attention');
      const entry = { role: 'от чувства', sourceRuleCode: bestSense.ruleCode, delta: bestSense.value };
      if (attention) attention.push(entry);
      else deltas.set('attention', [entry]);
    }

    const result: EditorCharacteristic[] = [...bases.entries()].map(([code, base]) => {
      const modifiers = this.aggregateModifiers(code, deltas.get(code) ?? []);
      const scopedModifiers = (scoped.get(code) ?? []).map((entry) => ({
        sourceRuleCode: entry.sourceRuleCode,
        sourceLabel: null,
        delta: entry.delta,
        target: code,
        scope: entry.scope,
      }));
      const delta = modifiers.reduce((sum, modifier) => sum + modifier.delta, 0);

      return {
        ruleCode: ruleCodes.get(code) ?? code,
        code,
        name: reference.ruleByCode(code)?.name ?? code,
        base,
        delta,
        value: CharacteristicNumber.from(base).modifyWith(delta).value,
        modifiers: [...modifiers, ...scopedModifiers],
      };
    });

    // 4.0) Агрегаты: база из спеки, вклады источников и общий сдвиг входят в delta.
    for (const [code, aggregate] of aggregates) {
      const row = result.find((characteristic) => characteristic.code === code);
      if (!row) continue;

      const contributions: { code: string; delta: number }[] = [];
      let sum = 0;
      let complete = true;
      for (const source of aggregate.sources) {
        const sourceRow = result.find((characteristic) => characteristic.code === source);
        if (!sourceRow) {
          complete = false;
          break;
        }

        const delta =
          new DimensionalNumber(sourceRow.value).toNumber() - new DimensionalNumber(aggregate.reference).toNumber();
        contributions.push({ code: source, delta });
        sum += delta;
      }
      if (!complete) continue;

      const points = Math.floor(sum / aggregate.points_per_step) * aggregate.step;
      row.base = aggregate.base;
      row.delta += points;
      row.value = CharacteristicNumber.from(aggregate.base).modifyWith(row.delta).value;
      row.contributions = contributions;
      row.contributionSum = sum;
      row.modifiers.unshift({
        sourceRuleCode: null,
        sourceLabel: 'вклады характеристик',
        delta: points,
        target: code,
        scope: null,
      });
    }

    // 4.1) Экипированное снаряжение: потолки по characteristic_limits с кодом.
    const finalValues = new Map(result.map((characteristic) => [characteristic.code, characteristic.value]));
    const equipmentContext = this.formulaContext(build, finalValues, reference, keywords);
    const limitResolveName = (code: string): string | null => reference.ruleByCode(code)?.name ?? null;
    const caps = new Map<
      string,
      { cap: DimensionalNumberValue; sourceRuleCode: string; limitFormula: string | null }
    >();
    for (const item of build.inventory) {
      const itemSpec = this.effectiveEquippedSpec(item, reference, keywords, build, equipmentContext);
      if (!itemSpec || item.ruleCode === null) continue;

      const rawCaps: { characteristic_code: string; cap: DimensionalNumberValue; limitFormula: string | null }[] = [];
      // Потолок, основанный на отсутствующей характеристике (у персонажа нет её базы), не применяется:
      // «reaction ≤ strength − 3» без Силы не должен ужимать Реакцию в отрицательные значения.
      for (const limit of itemSpec.armor?.characteristic_limits ?? []) {
        if (limit.limit.type === 'characteristic' && !finalValues.has(limit.limit.characteristic_code)) continue;
        rawCaps.push({
          characteristic_code: limit.characteristic_code,
          cap: this.formula.evaluateDimensional(limit.limit, equipmentContext),
          limitFormula: formulaLabel(limit.limit, limitResolveName),
        });
      }
      for (const limit of itemSpec.shield?.characteristic_limits ?? []) {
        if (limit.limit.type === 'characteristic' && !finalValues.has(limit.limit.characteristic_code)) continue;
        rawCaps.push({
          characteristic_code: limit.characteristic_code,
          cap: this.formula.evaluateDimensional(limit.limit, equipmentContext),
          limitFormula: formulaLabel(limit.limit, limitResolveName),
        });
      }
      for (const raw of rawCaps) {
        const existing = caps.get(raw.characteristic_code);
        if (!existing || new DimensionalNumber(raw.cap).compare(new DimensionalNumber(existing.cap)) < 0) {
          caps.set(raw.characteristic_code, {
            cap: raw.cap,
            sourceRuleCode: item.ruleCode,
            limitFormula: raw.limitFormula,
          });
        }
      }
    }
    for (const characteristic of result) {
      const capEntry = caps.get(characteristic.code);
      if (!capEntry) continue;
      if (new DimensionalNumber(characteristic.value).compare(new DimensionalNumber(capEntry.cap)) <= 0) continue;
      characteristic.value = capEntry.cap;
      characteristic.modifiers.push({
        sourceRuleCode: capEntry.sourceRuleCode,
        sourceLabel: null,
        delta: 0,
        target: characteristic.code,
        scope: null,
        limit: capEntry.cap,
        limitFormula: capEntry.limitFormula,
      });
    }

    // 5) Производные: значение = min/max финальных значений баз; своего значения/модификаторов нет.
    const values = new Map(result.map((characteristic) => [characteristic.code, characteristic.value]));
    for (const [code, parsed] of derivedFormulas) {
      const value = this.derivedCharacteristics.evaluateDerivedValue(parsed, (baseCode) => values.get(baseCode));
      if (value === null) continue;
      result.push({
        ruleCode: ruleCodes.get(code) ?? this.ruleIdOfCode(reference, code),
        code,
        name: reference.ruleByCode(code)?.name ?? code,
        base: value,
        delta: 0,
        value,
        modifiers: [],
      });
    }

    return result;
  }

  /**
   * Чувства: правила type 'sense' со значением — модификатором к Внимательности. Значение чувства
   * агрегируется из активных грантов `sense_modify` по общему правилу источников (макс+ и мин− у одного
   * источника, разные источники суммируются). Чувство без грантов = 0 (нормальное).
   */
  private buildSenses(build: CharacterBuild, reference: CharacterReferenceService): CharacterSenseValue[] {
    const byCode = new Map<string, Rule>();
    for (const rule of reference.rules()) {
      if (rule.type === 'sense') byCode.set(rule.code, rule);
    }

    const deltas = new Map<string, { role: string | null; sourceRuleCode: string | null; delta: number }[]>();
    const statusOverrides = new Map<string, SenseStatus>();
    const lightingBySense = new Map<string, LightingLevel>();
    this.forEachActiveGrant(build, reference, (grant, _rule, parameterSource) => {
      if (grant.type !== 'sense_modify') return;
      const delta = this.formula.evaluate(
        grant.amount,
        this.grantFormulaContext(build, new Map(), reference, [], parameterSource),
      );
      const source = grant.source_code === null ? null : reference.ruleByCode(grant.source_code);
      const entry = {
        role: source === null ? null : this.sourceRoleOf(source.type),
        sourceRuleCode: source?.code ?? null,
        delta,
      };
      const list = deltas.get(grant.sense_code);
      if (list) list.push(entry);
      else deltas.set(grant.sense_code, [entry]);
      if (grant.status) {
        const current = statusOverrides.get(grant.sense_code);
        if (current === undefined || SENSE_STATUS_RANK[grant.status] > SENSE_STATUS_RANK[current]) {
          statusOverrides.set(grant.sense_code, grant.status);
        }
      }
      if (grant.treat_as_good_down_to) {
        const current = lightingBySense.get(grant.sense_code);
        if (current === undefined || LIGHTING_LEVEL_RANK[grant.treat_as_good_down_to] > LIGHTING_LEVEL_RANK[current]) {
          lightingBySense.set(grant.sense_code, grant.treat_as_good_down_to);
        }
      }
    });

    return [...byCode.entries()].flatMap(([code, rule]) => {
      const modifiers = this.aggregateModifiers(code, deltas.get(code) ?? []);
      const value = modifiers.reduce((sum, modifier) => sum + modifier.delta, 0);
      const spec = rule.spec as SenseSpec;
      const granted = deltas.has(code) || statusOverrides.has(code) || lightingBySense.has(code);
      if (spec.auto_add !== true && !granted) return [];

      return [
        {
          ruleCode: rule.code,
          value,
          modifiers,
          status: statusOverrides.get(code) ?? spec.status,
          radius: spec.radius,
          treatAsGoodDownTo: lightingBySense.get(code),
        },
      ];
    });
  }

  /**
   * Ресурсы персонажа. Авто-добавляемые (ResourceSpec.auto_add, сейчас — ОД): лимит = limit.base
   * + сумма adjustments (формулы по характеристикам) + дары resource_limit_change; каждый вклад —
   * бонус/штраф с источником (попап ресурса). current — из сохранённого build.resources
   * (фолбэк — полный лимит), кламп к [0, лимит]. Не-авто ресурсы строятся только из активных грантов.
   */
  private buildResources(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    characteristics: EditorCharacteristic[],
    keywords: Keyword[],
  ): ResourceValue[] {
    const characteristicValues = new Map(characteristics.map((c) => [c.code, c.value]));
    const context = this.formulaContext(build, characteristicValues, reference, keywords);
    const storedByRuleId = new Map(build.resources.map((resource) => [resource.ruleCode, resource]));

    const result: ResourceValue[] = [];
    const grantedResources = new Map<string, { base: DimensionalNumberValue; bonuses: ResourceLimitBonus[] }>();
    const skipAbilityCodes = new Set<string>();
    if (
      this.ownsConcentrationAbility(build) &&
      !this.isConcentrationRequirementMet(characteristics, reference.rules())
    ) {
      skipAbilityCodes.add(CONCENTRATION_ABILITY_CODE);
    }
    this.forEachActiveGrant(
      build,
      reference,
      (grant, _rule, parameterSource) => {
        if (grant.type === 'resource') {
          const resourceRule = reference.ruleByCode(grant.resource_code);
          if (!resourceRule || grantedResources.has(resourceRule.code)) return;
          const base = typeof grant.limit === 'number' ? { base: grant.limit, size: 0 } : grant.limit;
          grantedResources.set(resourceRule.code, { base, bonuses: [] });

          return;
        }

        if (grant.type !== 'resource_limit_change') return;
        const resourceRule = reference.ruleByCode(grant.resource_code);
        const granted = resourceRule ? grantedResources.get(resourceRule.code) : undefined;
        if (!granted) return;
        granted.bonuses.push({
          sourceRuleCode: grant.source_code,
          sourceLabel: null,
          delta: this.formula.evaluate(grant.amount, this.withGrantParameters(context, parameterSource)),
        });
      },
      skipAbilityCodes,
    );

    for (const rule of reference.rules()) {
      if (rule.type !== 'resource') continue;
      const spec = rule.spec as ResourceSpec | undefined;
      if (spec?.auto_add !== true || !spec.limit) continue;

      const stored = storedByRuleId.get(rule.code);
      const rawBase = spec.limit.base;
      const base: DimensionalNumberValue = typeof rawBase === 'number' ? { base: rawBase, size: 0 } : rawBase;
      const bonuses: ResourceLimitBonus[] = [];
      let delta = 0;

      for (const adjustment of spec.limit.adjustments) {
        const amount = this.formula.evaluate(adjustment.value, context);
        delta += amount;
        bonuses.push({
          sourceRuleCode: this.ruleIdOfCode(reference, adjustment.source_code),
          sourceLabel: null,
          delta: amount,
        });
      }
      // Дары resource_limit_change (например «+2 ОД от Человек») — бонусы к лимиту.
      this.forEachActiveGrant(build, reference, (grant, _rule, parameterSource) => {
        if (grant.type !== 'resource_limit_change') return;
        const resourceRule = reference.ruleByCode(grant.resource_code);
        if (resourceRule?.code !== rule.code) return;
        const amount = this.formula.evaluate(grant.amount, this.withGrantParameters(context, parameterSource));
        const source = grant.source_code === null ? null : reference.ruleByCode(grant.source_code);
        delta += amount;
        bonuses.push({ sourceRuleCode: source?.code ?? null, sourceLabel: null, delta: amount });
      });

      // Лимит = база + дельты (сдвиг базы без смены размера, D38); минимум 0 («не может действовать»).
      const limit = { base: Math.max(0, base.base + delta), size: base.size };
      result.push({
        ruleCode: rule.code,
        current: this.clampCurrentToLimit(stored?.current ?? limit, limit),
        base,
        bonuses,
      });
    }

    // Неавтоматический ресурс существует только пока его даёт активный грант.
    for (const [ruleCode, granted] of grantedResources) {
      if (result.some((entry) => entry.ruleCode === ruleCode)) continue;
      const stored = storedByRuleId.get(ruleCode);
      const limitBase = Math.max(0, granted.base.base + granted.bonuses.reduce((sum, bonus) => sum + bonus.delta, 0));
      result.push({
        ruleCode,
        current: this.clampCurrentToLimit(stored?.current ?? { base: limitBase, size: granted.base.size }, {
          base: limitBase,
          size: granted.base.size,
        }),
        base: granted.base,
        bonuses: granted.bonuses,
      });
    }

    const tokenRule = reference.rules().find((item) => {
      if (item.type !== 'resource') return false;
      const spec = item.spec as ResourceSpec | undefined;

      return spec?.check_token === true;
    });
    if (
      tokenRule &&
      this.ownsConcentrationAbility(build) &&
      !result.some((entry) => entry.ruleCode === tokenRule.code)
    ) {
      result.push({
        ruleCode: tokenRule.code,
        current: { base: 0, size: 0 },
        base: { base: 0, size: 0 },
        bonuses: [],
      });
    }

    return result;
  }

  /** current не выше лимита и не ниже 0 (лимит мог упасть после правки характеристик/состояний). */
  private clampCurrentToLimit(current: DimensionalNumberValue, limit: DimensionalNumberValue): DimensionalNumberValue {
    return { base: Math.max(0, Math.min(limit.base, current.base)), size: current.size };
  }

  private applyRaceCharacteristics(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    bases: Map<string, DimensionalNumberValue>,
    ruleCodes: Map<string, string>,
  ): void {
    if (build.raceRuleCode === null) return;
    const rule = reference.ruleByCode(build.raceRuleCode);
    const spec = rule?.type === 'race' ? (rule.spec as RaceSpec | undefined) : undefined;
    for (const characteristic of spec?.characteristics ?? []) {
      ruleCodes.set(
        characteristic.characteristic_code,
        this.ruleIdOfCode(reference, characteristic.characteristic_code),
      );
      if (characteristic.mode === 'fixed') {
        bases.set(characteristic.characteristic_code, characteristic.base);
        continue;
      }
      const purchase = build.characteristicPurchases.find(
        (p) => p.characteristicCode === characteristic.characteristic_code,
      );
      const level = characteristic.purchase?.find((l) => l.cost === (purchase?.cost ?? 0));
      bases.set(characteristic.characteristic_code, level?.value ?? characteristic.base);
    }
  }

  /** Фиксированные базы характеристик расы (mode 'fixed'): бесплатный уровень характеристики. */
  private raceFixedBases(
    build: CharacterBuild,
    reference: CharacterReferenceService,
  ): Map<string, DimensionalNumberValue> {
    const result = new Map<string, DimensionalNumberValue>();
    if (build.raceRuleCode === null) return result;
    const rule = reference.ruleByCode(build.raceRuleCode);
    const spec = rule?.type === 'race' ? (rule.spec as RaceSpec | undefined) : undefined;
    for (const characteristic of spec?.characteristics ?? []) {
      if (characteristic.mode === 'fixed') result.set(characteristic.characteristic_code, characteristic.base);
    }

    return result;
  }

  /** Код характеристики дара (грант characteristic_parameter); null — способность не дар характеристики. */
  private parameterGrantCode(spec: AbilitySpec): string | null {
    if (spec.type === 'group') return null;
    const grants = spec.grants?.flatMap((entry) => entry.grants ?? []) ?? [];
    const parameter = grants.find((grant) => grant.type === 'characteristic_parameter');

    return parameter?.type === 'characteristic_parameter' ? parameter.characteristic_code : null;
  }

  /** Дополнительные бюджеты выбранной расы: только из `granted_budget` её способностей. */
  private extraBudgetsOf(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    rules: Rule[],
  ): Record<string, EditorExtraBudget> {
    const result: Record<string, EditorExtraBudget> = {};
    for (const ref of this.racialAbilityRefs(build, reference, rules)) {
      const rule = reference.ruleByCode(ref.ability_code);
      if (rule?.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      const budget = spec.granted_budget;
      if (!budget) continue;

      const label =
        rules.find((entry) => entry.code === budget.zone_code && entry.type === 'points')?.name ?? budget.zone_code;
      const entry = result[budget.zone_code] ?? {
        total: 0,
        spent: 0,
        exceeded: false,
        label,
        sources: [],
        access: [],
      };
      entry.total = (entry.total ?? 0) + budget.total;
      if (!entry.sources.includes(rule.code)) entry.sources.push(rule.code);
      for (const code of budget.access) {
        if (!entry.access.includes(code)) entry.access.push(code);
      }
      result[budget.zone_code] = entry;
    }

    return result;
  }

  /** Сумма активной доли покупки из дополнительного бюджета (ноль — доля не активна). */
  private extraShareAmount(
    ability: CharacterAbility,
    spec: AbilitySpec,
    share: { zoneCode: string; ruleCode?: string },
    paid: number,
    extra: EditorExtraBudget | undefined,
    extensions: PurchaseExtensionMap,
    caps: Map<string, Record<string, DimensionalNumberValue>>,
    cappedAbilities: ReadonlySet<string>,
  ): number {
    if (!share.ruleCode || !extra || spec.type === 'group') return 0;
    if (!extra.sources.includes(share.ruleCode) || !extra.access.includes(ability.ruleCode)) return 0;
    if (!cappedAbilities.has(ability.ruleCode)) return paid; // целая карточка без расового капа

    const cost = Object.values(spec.zones).find((entry): entry is Extract<typeof entry, { kind: 'parameter' }> =>
      Boolean(entry && entry.kind === 'parameter'),
    );
    const parameterCode = cost?.kind === 'parameter' ? cost.parameter_code : undefined;
    if (!parameterCode) return paid;

    const grant = extensions.get(`${ability.ruleCode}|${parameterCode}|${share.zoneCode}|${share.ruleCode}`);
    if (!grant) return 0; // без маркера действуют обычные расовые ограничения

    const cap = caps.get(ability.ruleCode)?.[parameterCode];
    const chosen = ability.parameters?.[parameterCode];
    if (cap === undefined || chosen === undefined) return 0;

    const aboveCap = Math.max(0, this.toNumber(chosen) - this.toNumber(cap));
    // Ниже капа вся покупка оплачивается зоной; выше — только ступени сверху, остальное идёт в базу.
    if (aboveCap === 0) return paid;

    const levels = Math.min(aboveCap, grant.extraLevels ?? aboveCap);

    return Math.min(paid, Math.max(0, grant.perUnit * levels));
  }

  /** Бюджеты и разложенная оплата покупок за один проход пересборки. */
  private buildBudgets(
    build: CharacterBuild,
    config: CharacterCreationConfig,
    race: EditorRace,
    reference: CharacterReferenceService,
    keywords: Keyword[] = [],
    mechanics: Mechanic[] = [],
  ): BudgetComputation {
    const spentByZone = new Map<string, number>();
    const rules = this.rulesOf(reference);
    const extensions = this.purchaseExtensionsOf(build, reference);
    const purchaseDiscounts = this.purchaseDiscountsOf(build, reference);
    const extraBudgets = this.extraBudgetsOf(build, reference, rules);
    const spentByAbility = new Map<string, Record<string, number>>();
    const caps = this.racialParameterCaps(build, reference, rules);
    const cappedAbilities = new Set(
      this.racialAbilityRefs(build, reference, rules)
        .filter((ref) => ref.parameters && Object.keys(ref.parameters).length > 0)
        .map((ref) => ref.ability_code),
    );
    const parameterAutoValues = this.racialAutomaticValues(build, reference, rules);
    const raceFixedBases = this.raceFixedBases(build, reference);
    // Уровни даров-навыков (D100): за подаренные уровни ОР не списываются, при апгрейде
    // дарованного навыка списывается только разница сверх подаренного уровня.
    const giftedLevels = this.giftedAbilityLevels(build, reference);
    const keywordCodeById = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const studyUnlocks = this.magicStudyUnlock.unlocksOf(build.abilities, rules, keywordCodeById);
    const learnedStudy = this.magicStudyUnlock.learnedEntries(build.abilities, rules);
    const skillUnlocks = this.skillStudyUnlock.unlocksOf(build.abilities, rules);
    for (const ability of build.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      const spec = rule?.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
      if (!spec || !rule) continue;
      if (spec.type === 'group') continue;
      const zoneCode = ability.zone ?? this.purchasableZoneOf(spec);
      if (!zoneCode) continue;
      const cost =
        this.scriptCostOf(rule, ability, reference) ??
        this.weaponFamilyCostOf(rule, ability, reference) ??
        spec.zones[zoneCode];
      if (!cost) continue;
      const resolveParameter = (code: string) =>
        this.parameterCostValue(build, rule, spec, code, parameterAutoValues, raceFixedBases);
      const total = this.totalCostAtLevel(cost, ability.level, resolveParameter);
      const giftedLevel = ability.gifted
        ? this.nativeLanguage.giftedFloor(ability)
        : spec.multiple === true
          ? 0
          : (giftedLevels.get(rule.code) ?? 0);
      let paid = total;
      if (giftedLevel > 0) {
        paid = ability.level > giftedLevel ? total - this.totalCostAtLevel(cost, giftedLevel, resolveParameter) : 0;
      }
      const freeRungs = this.skillStudyUnlock.paidRungsFree(ability, skillUnlocks, build.abilities);
      if (freeRungs > 0) {
        const freeCost = this.totalCostAtLevel(cost, Math.min(ability.level, freeRungs), resolveParameter);
        paid = Math.max(0, paid - freeCost);
      }
      if (this.magicPathStudyCost.usesPathStudyCost(spec, rules)) {
        const firstLevelCost = this.totalCostAtLevel(cost, 1, resolveParameter);
        paid =
          this.magicStudyUnlock.paidCostOverride(
            spec,
            studyUnlocks,
            learnedStudy,
            ability.domainCode ?? null,
            {
              ruleCode: ability.ruleCode,
              domainCode: ability.domainCode ?? null,
            },
            undefined,
            rule.code,
          ) ??
          this.magicPathStudyCost.instancePaid(
            build,
            rules,
            ability,
            paid,
            firstLevelCost,
            this.skipGrantPaid(build, rules, studyUnlocks, learnedStudy),
          );
      }
      // Скидка на покупку — до разбиения оплаты и до доплаты механик (surcharge).
      if (purchaseDiscounts.length > 0) {
        paid = this.purchaseDiscount.resolve(paid, spec.group_code, purchaseDiscounts).cost;
      }
      // Разкладываем оплату: базовая зона получает остаток, активные взносы — extra-зоны.
      let extraPaid = 0;
      const perAbility = spentByAbility.get(ability.ruleCode) ?? {};
      for (const share of ability.costShares ?? []) {
        if (!share.ruleCode) continue;
        const amount = this.extraShareAmount(
          ability,
          spec,
          share,
          paid - extraPaid,
          extraBudgets[share.zoneCode],
          extensions,
          caps,
          cappedAbilities,
        );
        if (amount <= 0) continue;
        extraPaid += amount;
        spentByZone.set(share.zoneCode, (spentByZone.get(share.zoneCode) ?? 0) + amount);
        perAbility[share.zoneCode] = (perAbility[share.zoneCode] ?? 0) + amount;
      }
      // Отрицательная цена (возврат очков) должна дойти до бюджета без обнуления.
      const basePaid = paid - extraPaid;
      spentByZone.set(zoneCode, (spentByZone.get(zoneCode) ?? 0) + basePaid);
      perAbility[zoneCode] = (perAbility[zoneCode] ?? 0) + basePaid;
      spentByAbility.set(ability.ruleCode, perAbility);
    }

    for (const [zoneCode, entry] of Object.entries(extraBudgets)) {
      entry.spent = spentByZone.get(zoneCode) ?? 0;
      entry.exceeded = entry.total !== null && entry.spent > entry.total;
    }

    // Пассивные механики на пересборе шага «Основа»: события движка механик пишут
    // доплату и ui-аннотации (за общие черты) в аккумуляторы контекста шага.
    const mechanicState = this.mechanicStateOf(
      build,
      reference,
      keywords,
      spentByAbility,
      new Set(Object.keys(extraBudgets)),
    );
    const mechanicContext: CharacterMechanicContext = {
      ...mechanicState,
      osSurchargeTotal: 0,
      surchargeItems: [],
    };
    this.mechanics.runEvent(
      PURCHASE_SURCHARGE_EVENT,
      mechanicContext,
      this.mechanics.resolveActive(this.mechanicBindingsOf(this.rulesOf(reference)), mechanics),
    );
    const mechanicDelta = mechanicContext.osSurchargeTotal;
    const surchargeItems = mechanicContext.surchargeItems.map((item) => ({ ...item }));
    const osSurcharge = surchargeItems.length > 0 ? { total: mechanicDelta, items: surchargeItems } : undefined;

    const characteristicPurchases =
      race.ruleCode !== null ? build.characteristicPurchases.reduce((sum, purchase) => sum + purchase.cost, 0) : 0;
    const effectiveMoney = this.effectiveMoneyBudget(config, this.activeMoneyGrants(build, reference));
    const moneySpent = effectiveMoney === null ? 0 : Math.max(0, effectiveMoney - build.money);
    const age = this.ageContextOf(build, reference)?.age ?? null;

    const budgets: EditorBudgets = {
      os: this.budget(
        config.osTotal,
        race.costOs + characteristicPurchases + (spentByZone.get('os') ?? 0) + mechanicDelta,
      ),
      ol: this.budget(age?.ol ?? null, spentByZone.get('ol') ?? 0),
      or: this.budget(config.orTotal, spentByZone.get('or') ?? 0),
      money: this.budget(effectiveMoney, moneySpent),
      extra: Object.keys(extraBudgets).length > 0 ? extraBudgets : undefined,
      osSurcharge,
    };

    return { budgets, spentByAbility, extensions };
  }

  /** Активные дары «стартовый капитал» (деньги): из выбранных особенностей богатства. */
  private activeMoneyGrants(
    build: CharacterBuild,
    reference: CharacterReferenceService,
  ): Extract<Grant, { type: 'money' }>[] {
    const result: Extract<Grant, { type: 'money' }>[] = [];
    this.forEachActiveGrant(build, reference, (grant) => {
      if (grant.type === 'money') result.push(grant);
    });

    return result;
  }

  /**
   * Эффективный лимит денег игры: особенность богатства меняет стартовый капитал.
   * Положительные (max) — фикс. сумма или % от лимита (большее); Нищий (min) — меньшее.
   * При отсутствии лимита (moneyBudget = null) — только фикс. сумма.
   */
  private effectiveMoneyBudget(
    config: CharacterCreationConfig,
    grants: Extract<Grant, { type: 'money' }>[],
  ): number | null {
    const grant = grants[0];
    if (!grant) return config.moneyBudget;
    const limit = config.moneyBudget;
    if (limit === null) return grant.fixed;

    const byPercent = Math.round((grant.percent / 100) * limit);

    return grant.apply === 'max' ? Math.max(grant.fixed, byPercent) : Math.min(grant.fixed, byPercent);
  }

  /** Возрастной контекст: правило 'age' ревизии + ступень по годам персонажа и таблице лет расы. */
  private ageContextOf(
    build: CharacterBuild,
    reference: CharacterReferenceService,
  ): { ageRule: Rule; age: Age } | null {
    // ageYears допускает runtime-undefined (старый/битый черновик) — трактуем как «возраст не выбран».
    if (build.ageYears == null) return null;
    const ageRule = reference.rules().find((rule) => rule.type === 'age');
    if (!ageRule) return null;
    const spec = ageRule.spec as AgeSpec | undefined;
    if (spec?.type !== 'age') return null;

    const stepName = this.ageStepNameOf(build, reference);
    if (!stepName) return null;
    const age = spec.ages.find((entry) => entry.name === stepName);
    if (!age) return null;

    return { ageRule, age };
  }

  /** Имя ступени по годам: первый диапазон [ageStart, ageEnd); за диапазонами — «Старый». */
  private ageStepNameOf(build: CharacterBuild, reference: CharacterReferenceService): string | null {
    const years = build.ageYears;
    if (years == null) return null;
    const ranges = this.ageYearsOf(build, reference);
    if (!ranges) return null;

    const range = ranges.find((entry) => years >= entry.ageStart && years < entry.ageEnd);

    return range?.age ?? 'Старый';
  }

  /** Таблица лет «годы → ступень» вида/расы, поднимаясь по parent_race_code. */
  private ageYearsOf(build: CharacterBuild, reference: CharacterReferenceService): AgeRange[] | null {
    if (build.raceRuleCode === null) return null;
    let current = reference.ruleByCode(build.raceRuleCode);
    let guard = 0;
    while (current && guard++ < 20) {
      if (current.type === 'race' || current.type === 'species') {
        const spec = current.spec as { age_years?: AgeRange[] } | undefined;
        if (spec?.age_years?.length) return spec.age_years;
      }
      const parent = (current.spec as { parent_race_code?: string | null } | undefined)?.parent_race_code;
      if (!parent) break;
      current = reference.ruleByCode(parent) ?? null;
    }

    return null;
  }

  /** Сводка «Личности» для модели редактора: возраст с эффектами, ОЛ/лимит, особенности богатства. */
  private buildPersonality(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    keywords: Keyword[],
  ): EditorPersonality {
    const ageRule = reference.rules().find((rule) => rule.type === 'age');
    const ageContext = this.ageContextOf(build, reference);
    const wealthRuleIds = this.wealthRuleIds(reference, keywords);
    const ageScale = this.ageScaleOf(ageRule, build, reference);
    const hasAgeTable = (this.ageYearsOf(build, reference) ?? []).length > 0;
    const ageEffects: EditorAgeEffect[] = (ageContext?.age.effects ?? []).map((effect) => ({
      characteristicCode: effect.characteristic_code,
      characteristicName: reference.ruleByCode(effect.characteristic_code)?.name ?? effect.characteristic_code,
      delta: effect.delta,
      scope: effect.scope ?? null,
    }));

    return {
      hasAgeRule: ageRule !== undefined,
      ageYears: build.ageYears,
      ageName: ageContext?.age.name ?? null,
      ol: ageContext?.age.ol ?? null,
      featureLimit: ageContext?.age.featureLimit ?? null,
      ageEffects,
      wealthRuleIds: [...wealthRuleIds],
      ageScale,
      defaultAgeYears: this.defaultAgeYearsOf(ageScale, hasAgeTable),
    };
  }

  /**
   * Дефолт возраста: минимум средней ступени шкалы, отсортированной по началу диапазона.
   * Только когда у расы есть таблица лет (иначе шкала «вырожденная» и средняя ступень бессмысленна).
   */
  private defaultAgeYearsOf(
    ageScale: { name: string; min: number; max: number | null }[],
    hasAgeTable: boolean,
  ): number | null {
    if (!hasAgeTable || ageScale.length === 0) return null;
    const sorted = [...ageScale].sort((a, b) => a.min - b.min);
    const middle = sorted[Math.floor(sorted.length / 2)];

    return middle?.min ?? null;
  }

  /**
   * Шкала возраста в порядке ступеней правила: диапазон лет каждой ступени из таблицы вида.
   * Ступени без диапазона («Старый») — открытый диапазон от последнего максимума таблицы.
   */
  private ageScaleOf(
    ageRule: Rule | undefined,
    build: CharacterBuild,
    reference: CharacterReferenceService,
  ): { name: string; min: number; max: number | null }[] {
    if (!ageRule) return [];
    const spec = ageRule.spec as AgeSpec | undefined;
    if (spec?.type !== 'age') return [];

    const ranges = this.ageYearsOf(build, reference) ?? [];
    const rangeByAge = new Map(ranges.map((entry) => [entry.age, entry]));
    const lastMax = ranges.length ? ranges[ranges.length - 1].ageEnd : 0;

    return spec.ages.map((age) => {
      const range = rangeByAge.get(age.name);
      if (range) return { name: age.name, min: range.ageStart, max: range.ageEnd };

      return { name: age.name, min: lastMax, max: null };
    });
  }

  /** ruleCode правил-способностей с признаком «Богатство» (особенности богатства). */
  private wealthRuleIds(reference: CharacterReferenceService, keywords: Keyword[]): Set<string> {
    const keywordCodes = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const result = new Set<string>();
    for (const rule of reference.rules()) {
      if (rule.type !== 'ability') continue;
      const isWealth = (rule.keywordIds ?? []).some((id) => keywordCodes.get(id) === 'wealth');
      if (isWealth) result.add(rule.code);
    }

    return result;
  }

  /** Правила ревизии из reference-сервиса (для диспетчера механик). */
  private rulesOf(reference: CharacterReferenceService): Rule[] {
    return reference.rules();
  }

  /** Срез правил для Engine: Mechanic не видит Rule. */
  private mechanicBindingsOf(rules: Rule[]): MechanicBinding[] {
    return MechanicBindingList.fromRules(rules);
  }

  /** Read-only снимок для механик: уровни способностей, признаки, расовые способности. */
  private mechanicStateOf(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    keywords: Keyword[],
    spentByAbility: Map<string, Record<string, number>> = new Map(),
    extraZones: ReadonlySet<string> = new Set(),
  ): MechanicState {
    const abilityLevels = new Map<string, number>();
    const abilityKeywords = new Map<string, Set<string>>();
    const keywordCodes = new Map<number, string>(keywords.map((keyword) => [keyword.id, keyword.code]));

    for (const ability of build.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      // Полностью оплаченная из дополнительного бюджета покупка не считается общей чертой.
      const shares = spentByAbility.get(rule.code);
      if (
        shares &&
        Object.entries(shares).some(([zone, amount]) => amount > 0 && extraZones.has(zone)) &&
        Object.entries(shares).every(([zone, amount]) => amount <= 0 || extraZones.has(zone))
      ) {
        continue;
      }
      // У множественного навыка несколько экземпляров (записей) — уровень для механик = max.
      const current = abilityLevels.get(rule.code) ?? 0;
      if (ability.level > current) abilityLevels.set(rule.code, ability.level);
      const set = new Set<string>();
      for (const keywordId of rule.keywordIds ?? []) {
        const code = keywordCodes.get(keywordId);
        if (code) set.add(code);
      }
      abilityKeywords.set(rule.code, set);
    }

    // Дары-навыки особенностей (D100) и производные уровни (D109) видят требования.
    for (const [code, level] of this.giftedAbilityLevels(build, reference)) {
      const current = abilityLevels.get(code) ?? 0;
      if (level > current) abilityLevels.set(code, level);
    }
    for (const [code, level] of this.derivedAbilityLevels(build, reference, keywords)) {
      if (level > 0) abilityLevels.set(code, level);
    }

    const racialAbilityCodes = this.racialAbilityCodes(build, reference, this.rulesOf(reference));

    return { abilityLevels, abilityKeywords, racialAbilityCodes };
  }

  private budget(total: number | null, spent: number): EditorBudget {
    return { total, spent, exceeded: total !== null && spent > total };
  }

  private buildAbilities(
    build: CharacterBuild,
    race: EditorRace,
    characteristics: EditorCharacteristic[],
    resources: ResourceValue[],
    reference: CharacterReferenceService,
    keywords: Keyword[],
    rules: Rule[],
    spentByAbility: Map<string, Record<string, number>> = new Map(),
    extensions: PurchaseExtensionMap = new Map(),
  ): EditorAbility[] {
    const snapshot = this.buildSnapshot(build, race, characteristics, resources, reference, keywords);
    const extraBudgets = this.extraBudgetsOf(build, reference, rules);
    const evaluator = new RequirementEvaluator();
    const racialCodes = this.racialAbilityCodes(build, reference, rules);
    const racialAutomaticCodes = this.racialAutomaticCodes(build, reference, rules);
    const parameterCaps = this.racialParameterCaps(build, reference, rules);
    const parameterAutoValues = this.racialAutomaticValues(build, reference, rules);
    const raceFixedBases = this.raceFixedBases(build, reference);
    const keywordCodes = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const chosenParameters = this.chosenParametersByCode(build, reference);
    // Дары-навыки (D100) и производные уровни (D109) — одинаковы для всех способностей.
    const giftedLevels = this.giftedAbilityLevels(build, reference);
    const derivedLevels = this.derivedAbilityLevels(build, reference, keywords);
    const studyUnlocks = this.magicStudyUnlock.unlocksOf(build.abilities, rules, keywordCodes);
    const learnedStudy = this.magicStudyUnlock.learnedEntries(build.abilities, rules);
    const skillUnlocks = this.skillStudyUnlock.unlocksOf(build.abilities, rules);

    const result: EditorAbility[] = [];
    for (const rule of rules) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec) continue;
      if (spec.type === 'group') continue;
      if (spec.zones && Object.keys(spec.zones).length === 0) continue;
      if (spec.knowledge_template_field || this.knowledge.isKnowledgeTemplate(rule.code)) continue;

      const zones: EditorAbilityZone[] = [];
      for (const [zoneCode, cost] of Object.entries(spec.zones ?? {})) {
        if (!cost) continue;
        zones.push({
          zoneCode,
          kind: cost.kind,
          maxLevel: this.maxLevelOf(cost),
          levelCosts: this.levelCosts(cost, (code) =>
            this.parameterCostValue(build, rule, spec, code, parameterAutoValues, raceFixedBases),
          ),
        });
      }
      // Синтетические зоны дополнительных бюджетов: цена уровня остаётся полной,
      // а фактическое списание лежит в spentByZone. Базовая зона не искажается.
      for (const zoneCode of Object.keys(extraBudgets)) {
        if (!extraBudgets[zoneCode].access.includes(rule.code)) continue;
        if (zones.some((zone) => zone.zoneCode === zoneCode)) continue;
        const baseZone = zones.find((zone) => zone.kind !== 'automatic');
        if (!baseZone) continue;
        zones.push({
          zoneCode,
          kind: baseZone.kind,
          maxLevel: 1,
          levelCosts: [baseZone.levelCosts[0] ?? 0],
        });
      }
      const maxLevel = Math.max(1, ...zones.map((zone) => zone.maxLevel));
      // Экземпляры множественного навыка (записи одного ruleCode; у не-multiple — один-единственный).
      const instances = build.abilities.filter((ability) => ability.ruleCode === rule.code);
      const chosen = instances[0];
      const instanceLevel = instances.reduce((max, instance) => (instance.level > max ? instance.level : max), 0);
      const multiple = spec.multiple === true;
      // Бесплатна по зоне (automatic) или дана расой автоматически (automatic: true).
      const automatic = zones.some((zone) => zone.kind === 'automatic') || racialAutomaticCodes.has(rule.code);
      const racial = racialCodes.has(rule.code);
      // Видна в каталоге этапа: общая черта (common), предоставленная расой, черта характеристик
      // (свой блок «Характеристики» — EditorInnateMatrix) или уже взятая; иначе скрыта.
      // Дар (gift — параметрическая способность вроде «Ядро X»/«Кристалл X») сверх этого
      // требует ссылки расы: «Даёт способности» (automatic) или «Даёт приобрести» (покупка).
      // Без ссылки расы дар недоступен, даже если у него признак «Характеристика».
      const hasCommon = (rule.keywordIds ?? []).some((id) => keywordCodes.get(id) === 'common');
      const characteristic = (rule.keywordIds ?? []).some((id) => keywordCodes.get(id) === 'characteristic');
      const gift = (rule.keywordIds ?? []).some((id) => keywordCodes.get(id) === 'gift');
      const visible = hasCommon || racial || (characteristic && !gift) || instances.length > 0;
      // Получена даром-навыком особенности (D100): уровень из гранта, снять нельзя.
      const giftedLevel = giftedLevels.get(rule.code) ?? 0;
      const gifted = giftedLevel > 0;
      // Производный уровень (D109) и агрегат «Развитие X» (D108): не покупаются,
      // уровень вычисляется (напр. «Ближний бой», «Развитие восприятия»).
      const derivedLevel = spec.derived_level || spec.aggregate ? (derivedLevels.get(rule.code) ?? 0) : 0;
      // Улучшение (parent_ability_code): требование родителя синтезируется автоматически
      // (взять улучшение можно только если родительская способность взята) и объединяется
      // с прописанными в карточке требованиями уровня.
      const parentRequirement: Requirement | null = spec.parent_ability_code
        ? { type: 'has_ability', ability_code: spec.parent_ability_code, min_level: 1 }
        : null;

      const levels: EditorAbilityLevel[] = [];
      // Взятие уровня N подразумевает владение уровнями 1..N, поэтому требования
      // накапливаются: для уровня N проверяются требования всех уровней до N включительно.
      // У множественных навыков has_ability-требования домен-скоупированы (см. instances ниже).
      const accumulatedRequirements: Requirement[] = [];
      for (let level = 1; level <= maxLevel; level++) {
        const requirements = spec.requirements?.find((entry) => entry.level === level)?.requirements ?? [];
        accumulatedRequirements.push(...requirements);
        const all = parentRequirement ? [parentRequirement, ...accumulatedRequirements] : accumulatedRequirements;
        const hasRequirements = all.length > 0;
        levels.push({
          level,
          met: !hasRequirements || evaluator.evaluateAll(all, snapshot),
          reason: hasRequirements ? evaluator.failureSummary(all, snapshot) : null,
          unmetReasons: hasRequirements ? evaluator.failureReasons(all, snapshot) : [],
          unmetAbilities: hasRequirements ? evaluator.unmetAbilities(all, snapshot) : [],
        });
      }
      this.applyParentKnowledgeField(levels, spec, build);
      this.applyMagicStudyGate(
        levels,
        spec,
        rule,
        keywordCodes,
        studyUnlocks,
        learnedStudy,
        rule.code,
        snapshot,
        rules,
      );

      // Пер-экземплярные требования множественного навыка: has_ability проверяется по экземплярам
      // с тем же доменом («Письменность того же языка», требование родителя-улучшения — тоже).
      const instanceLevelsOf = (domain: string, domainCode: string | null): EditorAbilityLevel[] => {
        const result: EditorAbilityLevel[] = [];
        const accumulated: Requirement[] = [];
        const domainContext = domainCode || domain;
        for (let level = 1; level <= maxLevel; level++) {
          const requirements = spec.requirements?.find((entry) => entry.level === level)?.requirements ?? [];
          accumulated.push(...requirements);
          const all = parentRequirement ? [parentRequirement, ...accumulated] : accumulated;
          const hasRequirements = all.length > 0;
          result.push({
            level,
            met: !hasRequirements || evaluator.evaluateAll(all, snapshot, domainContext),
            reason: hasRequirements ? evaluator.failureSummary(all, snapshot, domainContext) : null,
            unmetReasons: hasRequirements ? evaluator.failureReasons(all, snapshot, domainContext) : [],
            unmetAbilities: hasRequirements ? evaluator.unmetAbilities(all, snapshot, domainContext) : [],
          });
        }
        this.applyMagicStudyGate(
          result,
          spec,
          rule,
          keywordCodes,
          studyUnlocks,
          learnedStudy,
          rule.code,
          snapshot,
          rules,
        );

        return result;
      };

      const domainOptions = this.instanceDomainOptions(
        rules,
        build,
        spec,
        studyUnlocks,
        learnedStudy,
        snapshot,
        rule.code,
      );
      const firstLevelCost = zones.find((zone) => zone.levelCosts.length > 0)?.levelCosts[0] ?? 0;
      const skipGrantPaid = this.skipGrantPaid(build, rules, studyUnlocks, learnedStudy, snapshot);
      const pathCosts = domainOptions.map((option) => ({
        ...option,
        cost:
          this.magicStudyUnlock.paidCostOverride(
            spec,
            studyUnlocks,
            learnedStudy,
            option.code,
            null,
            snapshot,
            rule.code,
          ) ?? this.magicPathStudyCost.nextInstanceCost(build, rules, option.code, firstLevelCost, skipGrantPaid),
      }));
      const unusedPathCosts = pathCosts.filter(
        (option) =>
          !instances.some(
            (instance) => instance.domain === option.name || (instance.domainCode ?? null) === option.code,
          ),
      );

      result.push({
        ruleCode: rule.code,
        code: rule.code,
        name: rule.name,
        type: spec.type,
        description: rule.description,
        processSteps: spec.type === 'process' ? spec.process.steps : [],
        keywordIds: rule.keywordIds ?? [],
        zones,
        spentByZone: spentByAbility.get(rule.code),
        // Уровень: у множественного навыка — max по экземплярам; иначе выбранный,
        // либо от дара-навыка (D100), либо производный (D109/D108).
        level: multiple
          ? Math.max(instanceLevel, giftedLevel, derivedLevel)
          : (chosen?.level ?? (giftedLevel || derivedLevel)),
        levels,
        automatic,
        gifted,
        giftedLevel,
        // Производный уровень/агрегат: вычисляется автоматически, вручную не выбирается.
        derived: spec.derived_level != null || spec.aggregate != null,
        racial,
        visible,
        characteristic,
        characteristicCode: this.characteristicCodeOf(spec),
        groupCode: (spec as { group_code?: string | null }).group_code ?? null,
        parentCode: spec.parent_ability_code ?? null,
        multiple,
        domainRef: spec.domain_ref ?? null,
        knowledge: this.knowledge.isKnowledgeRule(rule.code),
        instances: multiple
          ? instances.map((instance) => {
              const zone = zones.find((entry) => entry.levelCosts.length > 0) ?? zones[0];
              const costs = zone?.levelCosts ?? [];
              const giftedFloor = instance.gifted ? this.nativeLanguage.giftedFloor(instance) : 0;
              const rawPaid = costs.slice(giftedFloor, instance.level).reduce((sum, cost) => sum + cost, 0);
              let paidCost =
                this.magicStudyUnlock.paidCostOverride(
                  spec,
                  studyUnlocks,
                  learnedStudy,
                  instance.domainCode ?? null,
                  {
                    ruleCode: rule.code,
                    domainCode: instance.domainCode ?? null,
                  },
                  snapshot,
                  rule.code,
                ) ??
                this.magicPathStudyCost.instancePaid(
                  build,
                  rules,
                  {
                    ruleCode: rule.code,
                    level: instance.level,
                    domain: instance.domain,
                    domainCode: instance.domainCode,
                  },
                  rawPaid,
                  firstLevelCost,
                  skipGrantPaid,
                );
              const freeRungs = this.skillStudyUnlock.paidRungsFree(
                { ...instance, ruleCode: rule.code },
                skillUnlocks,
                build.abilities,
              );
              if (freeRungs > 0) {
                const freeCost = costs
                  .slice(0, Math.min(instance.level, freeRungs))
                  .reduce((sum, cost) => sum + cost, 0);
                paidCost = Math.max(0, paidCost - freeCost);
              }

              return {
                domain: instance.domain ?? '',
                domainCode: instance.domainCode ?? null,
                fieldCode: instance.fieldCode ?? null,
                slots: instance.slots,
                level: instance.level,
                levels: instanceLevelsOf(instance.domain ?? '', instance.domainCode ?? null),
                paidCost,
                gifted: instance.gifted,
                bound: this.magicStudyUnlock.isBound(
                  studyUnlocks,
                  learnedStudy,
                  rule.code,
                  instance.domainCode ?? null,
                ),
              };
            })
          : [],
        // Домен одиночной способности (domain_ref без multiple): из единственной записи.
        domain: !multiple && spec.domain_ref ? (chosen?.domain ?? null) : null,
        domainCode: !multiple && spec.domain_ref ? (chosen?.domainCode ?? null) : null,
        domainOptions: pathCosts,
        nextInstanceCost: this.magicPathStudyCost.usesPathStudyCost(spec, rules)
          ? unusedPathCosts.length > 0
            ? Math.min(...unusedPathCosts.map((option) => option.cost))
            : undefined
          : undefined,
        parameters: this.editorParameters(
          rule,
          spec,
          chosen,
          automatic,
          parameterCaps,
          parameterAutoValues,
          chosenParameters,
          raceFixedBases,
          extensions,
        ),
      });
    }

    return result;
  }

  private applyParentKnowledgeField(levels: EditorAbilityLevel[], spec: AbilitySpec, build: CharacterBuild): void {
    if (spec.type === 'group') return;
    const field = spec.parent_knowledge_field;
    const parent = spec.parent_ability_code;
    if (!field || !parent) return;
    if (this.knowledge.hasFieldAtLeast(build.abilities, field)) return;
    const parentTaken = build.abilities.some((ability) => ability.ruleCode === parent && ability.level > 0);
    if (!parentTaken) return;
    const name = this.knowledge.fieldOf(field)?.name ?? field;
    const reason = `требуется знание типа «${name}»`;
    for (const level of levels) {
      level.met = false;
      level.reason = level.reason ? `${level.reason}; ${reason}` : reason;
      level.unmetReasons = [...(level.unmetReasons ?? []), reason];
    }
  }

  private applyMagicStudyGate(
    levels: EditorAbilityLevel[],
    spec: AbilitySpec,
    rule: Rule,
    keywordCodes: Map<number, string>,
    unlocks: Extract<Grant, { type: 'magic_study' }>[],
    learned: readonly MagicStudyLearned[],
    currentRuleCode: string,
    snapshot: CharacterSnapshot,
    rules: Rule[] = [],
  ): void {
    const codes = this.magicStudyUnlock.keywordCodesOf(rule, keywordCodes);
    const reason = this.magicStudyUnlock.failureReason(spec, codes, unlocks, learned, currentRuleCode, snapshot, rules);
    if (!reason) return;
    for (const level of levels) {
      if (level.met) {
        level.met = false;
        level.reason = reason;
      } else if (!level.reason) {
        level.reason = reason;
      } else if (!level.reason.includes(reason)) {
        level.reason = `${level.reason}; ${reason}`;
      }
      if (!(level.unmetReasons ?? []).includes(reason)) {
        level.unmetReasons = [...(level.unmetReasons ?? []), reason];
      }
    }
  }

  /** Параметры «X» покупки способности (для параметрических зон): диапазон с учётом потолка расы. */
  private editorParameters(
    rule: Rule,
    spec: AbilitySpec,
    chosen: CharacterAbility | undefined,
    automatic: boolean,
    caps: Map<string, Record<string, DimensionalNumberValue>>,
    autoValues: Map<string, Record<string, DimensionalNumberValue>>,
    chosenParameters: Map<string, Record<string, number>> = new Map(),
    raceFixedBases: Map<string, DimensionalNumberValue> = new Map(),
    extensions: PurchaseExtensionMap = new Map(),
  ): EditorAbilityParameter[] {
    if (spec.type === 'group') return [];
    const zoneCode = this.purchasableZoneOf(spec);
    const purchaseCost = zoneCode ? spec.zones[zoneCode] : undefined;
    if (
      !purchaseCost ||
      (purchaseCost.kind !== 'parameter' &&
        purchaseCost.kind !== 'parameter_table' &&
        purchaseCost.kind !== 'parameter_sum_tables')
    ) {
      return [];
    }

    const codes =
      purchaseCost.kind === 'parameter_sum_tables'
        ? (spec.parameters ?? [])
            .filter((parameter) => parameter.resolution === 'purchase')
            .map((parameter) => parameter.code)
        : [purchaseCost.parameter_code];

    const currentByCode = new Map<string, number>();
    for (const code of codes) {
      const raw = chosen?.parameters?.[code];
      currentByCode.set(code, raw === undefined ? 0 : this.toNumber(raw));
    }
    const poolUsed = [...currentByCode.values()].reduce((sum, value) => sum + value, 0);

    const result: EditorAbilityParameter[] = [];
    for (const code of codes) {
      const parameter = spec.parameters?.find((entry) => entry.code === code);
      if (!parameter) continue;

      const specMin = this.dimOf(parameter, 'min', 1);
      const specMax = this.dimOf(parameter, 'max', parameter.default);
      const raceCap = caps.get(rule.code)?.[parameter.code];
      const grants = [...extensions.values()].filter(
        (grant) => grant.abilityCode === rule.code && grant.parameterCode === parameter.code,
      );
      const hasExtension = grants.length > 0;
      const cap = raceCap;
      const autoValue = autoValues.get(rule.code)?.[parameter.code];
      let min = specMin;
      let max = cap !== undefined && this.dimLessThan(cap, specMax) ? cap : specMax;

      const grantCode = this.parameterGrantCode(spec);
      const raceFixed = grantCode === null ? null : (raceFixedBases.get(grantCode) ?? null);
      let freeStepCost = 0;
      const tableCosts =
        purchaseCost.kind === 'parameter_table'
          ? purchaseCost.costs
          : purchaseCost.kind === 'parameter_sum_tables'
            ? purchaseCost.tables[code]
            : undefined;
      if (raceFixed !== null) {
        if (this.dimLessThan(min, raceFixed)) min = raceFixed;
        if (tableCosts) freeStepCost = tableCosts[new DimensionalNumber(raceFixed).toString()] ?? 0;
      }

      // Автоматический дар расы («Даёт способности»: кристалл 4↓) — бесплатная база:
      // ниже неё не спускаемся, а её ступень в таблице цен бесплатна.
      if (autoValue !== undefined) {
        if (this.dimLessThan(min, autoValue)) min = autoValue;
        if (tableCosts) {
          const autoCost = tableCosts[new DimensionalNumber(autoValue).toString()] ?? 0;
          if (autoCost > freeStepCost) freeStepCost = autoCost;
        }
      }

      if (parameter.linked) {
        const other = chosenParameters.get(parameter.linked.ability_code)?.[parameter.linked.parameter_code] ?? 0;
        max = this.dimMax(parameter, max, other + parameter.linked.max_delta);
        min = this.dimMin(parameter, min, other - parameter.linked.max_delta);
      }

      if (purchaseCost.kind === 'parameter_sum_tables') {
        const current = currentByCode.get(code) ?? 0;
        const remaining = purchaseCost.max_level - (poolUsed - current);
        max = this.dimMax(parameter, max, remaining);
      }
      const unrestrictedMax = hasExtension ? specMax : max;

      let value: DimensionalNumberValue;
      const chosenValue = chosen?.parameters?.[parameter.code];
      if (chosenValue !== undefined) {
        value = typeof chosenValue === 'number' ? { base: chosenValue, size: 0 } : chosenValue;
      } else if (automatic) {
        value = autoValue ?? cap ?? this.dimOf(parameter, 'default', 1);
      } else if (raceFixed !== null) {
        value = raceFixed;
      } else {
        value = { base: 0, size: 0 };
      }

      const steps = tableCosts ? this.parameterSteps(tableCosts, min, max) : [];

      result.push({
        code: parameter.code,
        label: parameter.label,
        description: parameter.description,
        value,
        min,
        max,
        unrestrictedMax,
        perUnit: purchaseCost.kind === 'parameter' ? purchaseCost.per_unit : 0,
        extensionUnitCost: grants[0]?.perUnit,
        costs: tableCosts,
        steps,
        raceCap,
        cappedByRace: cap !== undefined,
        freeValue:
          raceFixed !== null
            ? this.toNumber(raceFixed)
            : automatic
              ? this.toNumber(autoValue ?? { base: 0, size: 0 })
              : 0,
        freeStepCost,
      });
    }

    return result;
  }

  /** Ступени табличной цены: значения (размерные) из ключей costs в возрастающем порядке, в пределах [min, max]. */
  private parameterSteps(
    costs: Record<string, number>,
    min: DimensionalNumberValue,
    max: DimensionalNumberValue,
  ): EditorParameterStep[] {
    return Object.entries(costs)
      .map(([key, cost]) => ({ value: DimensionalNumber.parse(key), cost }))
      .filter((step) => !this.dimLessThan(step.value, min) && !this.dimLessThan(max, step.value))
      .sort((a, b) => this.dimRank(a.value) - this.dimRank(b.value));
  }

  /** Числовой ранг размерного значения для сравнения/сортировки (base × 2^size, без округления). */
  private dimRank(value: DimensionalNumberValue): number {
    return value.base * Math.pow(2, value.size);
  }

  private dimLessThan(a: DimensionalNumberValue, b: DimensionalNumberValue): boolean {
    return this.dimRank(a) < this.dimRank(b);
  }

  /** Сжатие максимума параметра: не выше связанного + delta (по базе/рангу, спека задаёт размерность). */
  private dimMax(
    parameter: AbilityParameter,
    current: DimensionalNumberValue,
    capByDelta: number,
  ): DimensionalNumberValue {
    const value = this.toNumber(current);
    const bound = { base: Math.min(value, capByDelta), size: 0 };

    return this.dimLessThan(bound, current) ? bound : current;
  }

  private dimMin(
    parameter: AbilityParameter,
    current: DimensionalNumberValue,
    capByDelta: number,
  ): DimensionalNumberValue {
    const value = this.toNumber(current);
    const bound = { base: Math.max(value, capByDelta), size: 0 };

    return this.dimLessThan(current, bound) ? bound : current;
  }

  /** Код характеристики, на которую влияет черта (грант characteristic_modify/characteristic_parameter); null — нет. */
  private characteristicCodeOf(spec: AbilitySpec): string | null {
    if (spec.type === 'group') return null;
    const grants = spec.grants?.flatMap((entry) => entry.grants ?? []) ?? [];
    const modify = grants.find(
      (grant) => grant.type === 'characteristic_modify' || grant.type === 'characteristic_parameter',
    );
    if (modify?.type === 'characteristic_modify') return modify.characteristic_code;
    if (modify?.type === 'characteristic_parameter') return modify.characteristic_code;

    return null;
  }

  private dimOf(
    parameter: AbilityParameter,
    key: 'min' | 'max' | 'default',
    fallback: DimensionalNumberValue | number,
  ): DimensionalNumberValue {
    const raw = parameter[key];
    if (raw === undefined) return typeof fallback === 'number' ? { base: fallback, size: 0 } : fallback;

    return typeof raw === 'number' ? { base: raw, size: 0 } : raw;
  }

  /** Группирующие правила (type 'group') с их участниками из плоского списка способностей. */
  private buildGroups(rules: Rule[], abilities: EditorAbility[]): EditorAbilityGroup[] {
    const byGroupCode = new Map<string, EditorAbility[]>();
    for (const ability of abilities) {
      if (!ability.groupCode) continue;
      const list = byGroupCode.get(ability.groupCode);
      if (list) list.push(ability);
      else byGroupCode.set(ability.groupCode, [ability]);
    }

    const result: EditorAbilityGroup[] = [];
    for (const rule of rules) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as { type?: string; selectLimit?: number } | undefined;
      if (spec?.type !== 'group') continue;
      result.push({
        ruleCode: rule.code,
        code: rule.code,
        name: rule.name,
        description: rule.description,
        selectLimit: spec.selectLimit ?? -1,
        members: byGroupCode.get(rule.code) ?? [],
      });
    }

    return result;
  }

  private buildSnapshot(
    build: CharacterBuild,
    race: EditorRace,
    characteristics: EditorCharacteristic[],
    resources: ResourceValue[],
    reference: CharacterReferenceService,
    keywords: Keyword[],
  ): CharacterSnapshot {
    const abilityLevels = new Map<string, number>();
    const abilityKeywords = new Map<string, Set<string>>();
    const abilityInstances = new Map<string, { domain: string; domainCode: string | null; level: number }[]>();
    const knowledgeLevels = new Map<string, number>();
    const keywordCodes = new Set<string>();
    const activeStateCodes = new Set(build.states.map((state) => state.stateRuleCode));

    const addKeywords = (rule: Rule | null | undefined): void => {
      if (!rule) return;
      for (const keywordId of rule.keywordIds ?? []) {
        const keyword = keywords.find((entry) => entry.id === keywordId);
        if (keyword) keywordCodes.add(keyword.code);
      }
    };

    if (race.ruleCode !== null) addKeywords(reference.ruleByCode(race.ruleCode));

    for (const ability of build.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      // У множественного навыка несколько экземпляров (записей) — уровень для требований = max.
      const current = abilityLevels.get(rule.code) ?? 0;
      if (ability.level > current) abilityLevels.set(rule.code, ability.level);
      const set = new Set<string>();
      for (const keywordId of rule.keywordIds ?? []) {
        const keyword = keywords.find((entry) => entry.id === keywordId);
        if (keyword) set.add(keyword.code);
      }
      abilityKeywords.set(rule.code, set);
      addKeywords(rule);
      // Знания: требования has_knowledge смотрят максимальный уровень по типу.
      if (ability.fieldCode) {
        const currentKnowledge = knowledgeLevels.get(ability.fieldCode) ?? 0;
        if (ability.level > currentKnowledge) knowledgeLevels.set(ability.fieldCode, ability.level);
      }
      // Экземпляры множественных навыков (для домен-скоупированных требований «того же языка»).
      if (ability.domain != null) {
        const list = abilityInstances.get(rule.code) ?? [];
        list.push({ domain: ability.domain, domainCode: ability.domainCode ?? null, level: ability.level });
        abilityInstances.set(rule.code, list);
      }
    }

    // Дары-навыки особенностей (D100) и производные уровни (D109): требования и механики видят их.
    for (const [code, level] of this.giftedAbilityLevels(build, reference)) {
      const current = abilityLevels.get(code) ?? 0;
      if (level > current) abilityLevels.set(code, level);
      const giftedRule = reference.ruleByCode(code);
      if (giftedRule) addKeywords(giftedRule);
    }
    for (const [code, level] of this.derivedAbilityLevels(build, reference, keywords)) {
      if (level > 0) abilityLevels.set(code, level);
    }

    // Автоматические ссылки расы считаются взятыми на 1 уровне. Без этого has_ability
    // не видит бесплатные trait-черты (пасть, когти, рога), которые не пишутся в build.abilities.
    for (const code of this.racialAutomaticCodes(build, reference, reference.rules())) {
      if ((abilityLevels.get(code) ?? 0) < 1) abilityLevels.set(code, 1);
    }

    // Уровни владения оружием по семьям: из «Владение оружием» (domain_ref 'weapon-family').
    const proficiencyLevels = this.weaponProficiency.weaponProficiencyLevels(build.abilities, reference.rules());
    // Тэги → семейства оружия с этим тэгом: вычисляются из предметов (proficiency_family_code + keywordIds).
    const familyTags = this.weaponFamilyTagsOf(reference, keywords);

    const characteristicValues = new Map<string, DimensionalNumberValue>();
    for (const characteristic of characteristics) {
      characteristicValues.set(characteristic.code, characteristic.value);
    }
    const masteryValues = this.weaponMasteryValues(reference, proficiencyLevels, familyTags, characteristicValues);

    // Лимиты ресурсов из вычисленных ресурсов (в т.ч. авто-Од): лимит = база + сумма бонусов (мин 0).
    // Код ресурса — из правила; неизвестный код остаётся без лимита (требование «есть ресурс» не пройдёт).
    const resourceCodeByRuleId = new Map<string, string>();
    for (const rule of reference.rules()) {
      if (rule.type === 'resource') resourceCodeByRuleId.set(rule.code, rule.code);
    }
    const resourceLimits = new Map<string, number | DimensionalNumberValue>();
    for (const resource of resources) {
      const code = resourceCodeByRuleId.get(resource.ruleCode);
      if (!code) continue;
      const delta = resource.bonuses.reduce((sum, bonus) => sum + bonus.delta, 0);
      resourceLimits.set(code, { base: Math.max(0, resource.base.base + delta), size: resource.base.size });
    }
    // Дары ресурсов, которых в ревизии нет (или не-авто): лимит из грантов (как раньше).
    this.forEachActiveGrant(build, reference, (grant, _rule, parameterSource) => {
      if (grant.type === 'resource' || grant.type === 'resource_limit_change') {
        if (resourceLimits.has(grant.resource_code)) return;
      }
      if (grant.type === 'resource') {
        resourceLimits.set(grant.resource_code, grant.limit);
      } else if (grant.type === 'resource_limit_change') {
        const delta = this.formula.evaluate(
          grant.amount,
          this.grantFormulaContext(build, characteristicValues, reference, keywords, parameterSource),
        );
        const existing = resourceLimits.get(grant.resource_code);
        resourceLimits.set(grant.resource_code, (existing === undefined ? 0 : this.toNumber(existing)) + delta);
      }
    });

    const abilityNames = new Map<string, string>();
    const characteristicNames = new Map<string, string>();
    const resourceNames = new Map<string, string>();
    for (const rule of reference.rules()) {
      if (rule.type === 'ability') abilityNames.set(rule.code, rule.name);
      else if (rule.type === 'characteristic') characteristicNames.set(rule.code, rule.name);
      else if (rule.type === 'resource' || rule.type === 'points') resourceNames.set(rule.code, rule.name);
    }
    const keywordNames = new Map(keywords.map((keyword) => [keyword.code, keyword.name]));
    const keywordCodeById = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const magicPaths = new Set<string>();
    this.forEachActiveGrant(build, reference, (grant) => {
      if (grant.type === 'magic_path') magicPaths.add(grant.path_code);
    });
    const magicPathNames = new Map<string, string>();
    const magicPathExperience = new Map<string, number>();
    const magicPathCovers = new Map<string, Set<string>>();
    for (const rule of reference.rules()) {
      if (rule.type !== 'magic_path') continue;
      magicPathNames.set(rule.code, rule.name);
      magicPathExperience.set(
        rule.code,
        this.magicStudyUnlock.pathExperience(build.abilities, reference.rules(), rule.code, keywordCodeById),
      );
      magicPathCovers.set(rule.code, this.magicStudyUnlock.coveredPathCodes(reference.rules(), rule.code));
    }

    return {
      abilityLevels,
      abilityKeywords,
      abilityInstances,
      knowledgeLevels,
      weaponProficiencyLevels: proficiencyLevels,
      weaponMasteryValues: masteryValues,
      weaponFamilyTags: familyTags,
      characteristicValues,
      resourceLimits,
      keywordCodes,
      activeStateCodes,
      abilityNames,
      keywordNames,
      characteristicNames,
      resourceNames,
      magicPathNames,
      magicPaths,
      magicPathExperience,
      magicPathCovers,
      keywordAbilities: this.keywordAbilityRows(build, reference, keywords),
      languageScripts: scriptLiteracyService.languageScriptIndex(reference.rules()),
    };
  }

  /** Референсы способностей, доступных расе (свои + наследуемые от видов). */
  private racialAbilityRefs(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    rules: Rule[],
  ): RaceAbilityRef[] {
    if (build.raceRuleCode === null) return [];

    const raceRule = reference.ruleByCode(build.raceRuleCode);
    const spec = raceRule?.type === 'race' ? (raceRule.spec as RaceSpec | undefined) : undefined;
    if (!spec) return [];

    const rulesByCode = new Map(rules.map((rule) => [rule.code, rule]));

    return [
      ...(spec.abilities ?? []),
      ...this.raceSpecService.collectInheritedAbilities(spec.parent_race_code, rulesByCode),
    ];
  }

  /** Коды способностей, доступных расе (свои + наследуемые от видов). */
  private racialAbilityCodes(build: CharacterBuild, reference: CharacterReferenceService, rules: Rule[]): Set<string> {
    return new Set(this.racialAbilityRefs(build, reference, rules).map((ref) => ref.ability_code));
  }

  /** Коды способностей, которые раса даёт бесплатно (automatic: true, свои + наследуемые). */
  private racialAutomaticCodes(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    rules: Rule[],
  ): Set<string> {
    return new Set(
      this.racialAbilityRefs(build, reference, rules)
        .filter((ref) => ref.automatic)
        .map((ref) => ref.ability_code),
    );
  }

  /** Потолки параметров «X» способностей у расы (код способности → код параметра → значение). */
  private racialParameterCaps(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    rules: Rule[],
  ): Map<string, Record<string, DimensionalNumberValue>> {
    const caps = new Map<string, Record<string, DimensionalNumberValue>>();
    for (const ref of this.racialAbilityRefs(build, reference, rules)) {
      if (!ref.parameters) continue;
      for (const [code, value] of Object.entries(ref.parameters)) {
        const existing = caps.get(ref.ability_code);
        if (existing && existing[code]) {
          const current = this.toNumber(existing[code]);
          const next = this.toNumber(value);
          if (next > current) existing[code] = value;
        } else if (existing) {
          existing[code] = value;
        } else {
          caps.set(ref.ability_code, { [code]: value });
        }
      }
    }

    return caps;
  }

  /**
   * Автоматические значения параметров «X» у расы (automatic: true): код способности → параметр → значение.
   * Служат бесплатной базой: докупка сверх этого значения оплачивается (Аэрон: «Сопротивление магии 2» + опции 3–5).
   */
  private racialAutomaticValues(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    rules: Rule[],
  ): Map<string, Record<string, DimensionalNumberValue>> {
    const values = new Map<string, Record<string, DimensionalNumberValue>>();
    for (const ref of this.racialAbilityRefs(build, reference, rules)) {
      if (!ref.automatic || !ref.parameters) continue;
      for (const [code, value] of Object.entries(ref.parameters)) {
        const existing = values.get(ref.ability_code);
        if (existing && existing[code]) {
          const current = this.toNumber(existing[code]);
          const next = this.toNumber(value);
          if (next > current) existing[code] = value;
        } else if (existing) {
          existing[code] = value;
        } else {
          values.set(ref.ability_code, { [code]: value });
        }
      }
    }

    return values;
  }

  /**
   * Выбранные значения параметров способностей персонажа по коду правила: для связей параметров
   * («Врождённая Стойкость X» зависит от «Врождённой Силы X»).
   */
  private chosenParametersByCode(
    build: CharacterBuild,
    reference: CharacterReferenceService,
  ): Map<string, Record<string, number>> {
    const result = new Map<string, Record<string, number>>();
    for (const ability of build.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      if (!ability.parameters) continue;
      const entries: Record<string, number> = {};
      for (const [code, value] of Object.entries(ability.parameters)) {
        entries[code] = this.toNumber(value);
      }
      result.set(rule.code, entries);
    }

    return result;
  }

  private ownsConcentrationAbility(build: CharacterBuild): boolean {
    return build.abilities.some((ability) => ability.ruleCode === CONCENTRATION_ABILITY_CODE && ability.level >= 1);
  }

  private isConcentrationRequirementMet(characteristics: EditorCharacteristic[], rules: Rule[]): boolean {
    const codes = new Set(
      rules
        .filter((candidate) => {
          const spec = candidate.spec as CharacteristicSpec | undefined;

          return candidate.type === 'characteristic' && spec?.concentration_threshold === true;
        })
        .map((candidate) => candidate.code),
    );
    if (codes.size === 0) return false;
    const minimum = new DimensionalNumber({ base: 5, size: 0 });

    return characteristics.some(
      (characteristic) =>
        codes.has(characteristic.code) && CharacteristicNumber.from(characteristic.value).compare(minimum) >= 0,
    );
  }

  /**
   * Обходит активные дары выбранных и автоматических расовых способностей. Дар уровня L:
   * permanent (по умолчанию) действует на всех уровнях >= L, non-permanent — строго на уровне L.
   */
  private forEachActiveGrant(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    callback: (
      grant: Grant,
      rule: Rule,
      parameterSource: { spec: AbilitySpec; parameters: CharacterAbility['parameters'] | undefined },
    ) => void,
    skipAbilityCodes: ReadonlySet<string> = new Set(),
  ): void {
    for (const ability of build.abilities) {
      if (ability.level < 1) continue;
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      if (skipAbilityCodes.has(rule.code)) continue;
      const spec = rule.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
      if (!spec || spec.type === 'group') continue;

      for (const entry of spec.grants ?? []) {
        if (entry.level > ability.level) continue;
        for (const grant of entry.grants) {
          const permanent = grant.permanent !== false;
          if (!permanent && entry.level !== ability.level) continue;
          callback(this.resolveGrant(grant, ability, spec), rule, { spec, parameters: ability.parameters });
        }
      }
    }

    // Автоматические расовые способности: дары применяются как на уровне 1.
    // Если способность уже выбрана персонажем (докупка сверх авто-значения) — грант уже применён выше,
    // иначе автоматический грант задвоится.
    const rules = this.rulesOf(reference);
    const chosenRuleIds = new Set(build.abilities.map((ability) => ability.ruleCode));
    for (const ref of this.racialAbilityRefs(build, reference, rules)) {
      if (!ref.automatic) continue;
      const rule = reference.ruleByCode(ref.ability_code);
      if (!rule) continue;
      if (chosenRuleIds.has(rule.code)) continue;
      const spec = rule.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
      if (!spec || spec.type === 'group') continue;

      for (const entry of spec.grants ?? []) {
        for (const grant of entry.grants) {
          const permanent = grant.permanent !== false;
          if (!permanent && entry.level !== 1) continue;
          callback(this.resolveGrant(grant, { parameters: ref.parameters }, spec), rule, {
            spec,
            parameters: ref.parameters,
          });
        }
      }
    }
  }

  /**
   * Обходит дары способностей с вычисляемым уровнем, которых нет в build.abilities:
   * агрегаты «Развитие X» (D108) и производные навыки (D109, напр. «Навыки боя»). Уровень
   * вычисляется по взятым методам/опыту (derivedAbilityLevels), а гранты уровня ≤ level
   * применяются как у выбранной способности.
   */
  private grantScope(
    grant: Extract<Grant, { type: 'characteristic_modify' }>,
    reference: CharacterReferenceService,
  ): string | null {
    const parts: string[] = [];
    const checks = grant.check_codes ?? [];
    if (checks.length) {
      parts.push(checks.map((code) => reference.ruleByCode(code)?.name ?? code).join(', '));
    }
    const damageTypes = grant.damage_type_codes ?? [];
    for (const code of damageTypes) {
      const spec = reference.ruleByCode(code)?.spec as DamageTypeSpec | undefined;
      const genitive = spec?.forms?.genitive;
      parts.push(genitive ? `против ${genitive}` : `против урона «${reference.ruleByCode(code)?.name ?? code}»`);
    }
    const groups = grant.damage_type_groups ?? [];
    for (const group of groups) parts.push(`против ${DAMAGE_GROUP_LABELS[group] ?? `группы «${group}»`}`);

    return parts.length ? parts.join(' · ') : null;
  }

  private forEachAggregateGrant(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    keywords: Keyword[],
    callback: (grant: Grant, rule: Rule) => void,
  ): void {
    const derivedLevels = this.derivedAbilityLevels(build, reference, keywords);
    for (const rule of reference.rules()) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      const computed = spec.aggregate || spec.derived_level;
      if (!computed) continue;
      const level = derivedLevels.get(rule.code) ?? 0;
      if (level < 1) continue;

      for (const entry of spec.grants ?? []) {
        if (entry.level > level) continue;
        for (const grant of entry.grants) {
          const permanent = grant.permanent !== false;
          if (!permanent && entry.level !== level) continue;
          callback(this.resolveGrant(grant, { parameters: undefined }, spec), rule);
        }
      }
    }
  }

  /** Резолвит параметрические гранты: 'resistance', 'characteristic_modify', 'characteristic_parameter'. */
  private resolveGrant(grant: Grant, ability: Pick<CharacterAbility, 'parameters'>, spec: AbilitySpec): Grant {
    if (grant.type === 'resistance') {
      const value = grant.value;
      if (typeof value !== 'object' || !('type' in value) || value.type !== 'parameter' || !('per_unit' in value)) {
        return grant;
      }
      const x = this.parameterValueOf(spec, ability.parameters, value.parameter_code);

      return { ...grant, value: { base: x * value.per_unit, size: 0 } };
    }

    if (grant.type === 'characteristic_parameter') {
      const x = this.parameterDimensionalValueOf(spec, ability.parameters, grant.parameter_code);

      return {
        ...grant,
        type: 'characteristic',
        value: { base: x.base * grant.per_unit, size: x.size },
      } as Grant;
    }

    return grant;
  }

  /** Значение параметра способности: из выбора, иначе дефолт спеки. */
  private parameterValueOf(
    spec: AbilitySpec,
    parameters: CharacterAbility['parameters'] | undefined,
    code: string,
  ): number {
    if (spec.type === 'group') return 1;
    const chosen = parameters?.[code];
    if (chosen !== undefined) return this.toNumber(chosen);

    const parameter = spec.parameters?.find((p) => p.code === code);
    if (parameter) return this.toNumber(parameter.default);

    return 1;
  }

  /** Размерное значение параметра (для грантов «дать характеристику»): выбранное или дефолт спеки. */
  private parameterDimensionalValueOf(
    spec: AbilitySpec,
    parameters: CharacterAbility['parameters'] | undefined,
    code: string,
  ): DimensionalNumberValue {
    if (spec.type === 'group') return { base: 1, size: 0 };
    const chosen = parameters?.[code];
    if (chosen !== undefined) return typeof chosen === 'number' ? { base: chosen, size: 0 } : chosen;

    const parameter = spec.parameters?.find((p) => p.code === code);
    if (parameter) return this.dimOf(parameter, 'default', 1);

    return { base: 1, size: 0 };
  }

  /** Выжившие по источнику вклады характеристики. Сам отбор — у AggregateSourceDeltasService. */
  private aggregateModifiers(
    targetCode: string,
    entries: { role: string | null; sourceRuleCode: string | null; delta: number }[],
  ): CharacteristicModifier[] {
    return this.sourceDeltas
      .aggregateSourceDeltas(entries.map((entry) => ({ ...entry, source_code: entry.sourceRuleCode })))
      .map((entry) => this.modifierOf(entry, targetCode));
  }

  private modifierOf(
    entry: { sourceRuleCode: string | null; delta: number },
    targetCode: string,
  ): CharacteristicModifier {
    return {
      sourceRuleCode: entry.sourceRuleCode,
      sourceLabel: null,
      delta: entry.delta,
      target: targetCode,
      scope: null,
    };
  }

  private sourceRoleOf(ruleType: string): string {
    switch (ruleType) {
      case 'ability':
        return 'от мастерства';
      case 'item':
        return 'от предмета';
      case 'race':
        return 'от расы';
      case 'species':
        return 'от вида';
      case 'age':
        return 'от возраста';
      default:
        return 'от правила';
    }
  }

  private effectiveEquippedSpec(
    item: InventoryItem,
    reference: CharacterReferenceService,
    keywords: Keyword[],
    build?: CharacterBuild,
    context?: FormulaContext,
  ): ItemSpec | null {
    if (item.ruleCode === null) return null;
    const rule = reference.ruleByCode(item.ruleCode);
    const spec = rule?.type === 'item' ? (rule.spec as ItemSpec | undefined) : undefined;
    if (!rule || !spec || (!item.equipped && spec.innate !== true)) return null;
    const byId = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const codes = (rule.keywordIds ?? []).map((id) => byId.get(id)).filter((code): code is string => Boolean(code));
    const granted =
      build === undefined
        ? []
        : grantedItemService.modifierCodes(
            { abilities: build.abilities, raceRuleCode: build.raceRuleCode ?? null },
            item.ruleCode,
            reference.rules(),
          );
    const modifiers = [...(item.modifierRuleCodes ?? []), ...granted]
      .map((id) => reference.ruleByCode(id))
      .filter((entry): entry is Rule => entry !== null);
    const itemContext: FormulaContext = {
      characteristicValues: context?.characteristicValues ?? new Map(),
      abilityLevels: context?.abilityLevels ?? new Map(),
    };

    return this.itemModifiers.applyStack(spec, modifiers, codes, {
      evaluateDimensional: (formula) => this.safeItemDimensional(formula, itemContext),
      evaluateScalar: (formula) => this.safeItemScalar(formula, itemContext),
    }).spec;
  }

  /**
   * Формула предмета в редакторе не должна ронять расчёт листа:
   * без характеристики (или на раннем проходе) число деградирует до 0.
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

  private formulaContext(
    build: CharacterBuild,
    characteristicValues: Map<string, DimensionalNumberValue>,
    reference: CharacterReferenceService,
    keywords: Keyword[] = [],
  ): FormulaContext {
    const abilityLevels = new Map<string, number>();
    for (const ability of build.abilities) {
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      // У множественного навыка несколько экземпляров (записей) — уровень для формул = max.
      const current = abilityLevels.get(rule.code) ?? 0;
      if (ability.level > current) abilityLevels.set(rule.code, ability.level);
    }

    // Производные уровни (D109) и агрегаты «Развитие X» (D108): гранты от уровня ссылаются
    // на ability_code самого правила — подкладываем вычисленный уровень в контекст формул.
    for (const [code, level] of this.derivedAbilityLevels(build, reference, keywords)) {
      if (level > 0) abilityLevels.set(code, level);
    }

    return { characteristicValues, abilityLevels };
  }

  private grantFormulaContext(
    build: CharacterBuild,
    characteristicValues: Map<string, DimensionalNumberValue>,
    reference: CharacterReferenceService,
    keywords: Keyword[],
    parameterSource: { spec: AbilitySpec; parameters: CharacterAbility['parameters'] | undefined } | undefined,
  ): FormulaContext {
    return this.withGrantParameters(
      this.formulaContext(build, characteristicValues, reference, keywords),
      parameterSource,
    );
  }

  private withGrantParameters(
    context: FormulaContext,
    parameterSource: { spec: AbilitySpec; parameters: CharacterAbility['parameters'] | undefined } | undefined,
  ): FormulaContext {
    if (!parameterSource) return context;

    return {
      ...context,
      parameterValues: this.scalarParameterValues(parameterSource.spec, parameterSource.parameters),
    };
  }

  /** Скаляр параметра. `{ base, size: 0 }` — форма хранения скаляра в моках, не проекция размера. */
  private scalarParameterValues(
    spec: AbilitySpec,
    parameters: CharacterAbility['parameters'] | undefined,
  ): (code: string) => number | undefined {
    return (code) => {
      if (spec.type === 'group') return undefined;
      const declared = spec.parameters?.find((parameter) => parameter.code === code);
      if (declared?.kind === 'dimensional') {
        throw new Error(`Параметр «${code}» размерный и не входит в скалярную формулу`);
      }
      const chosen = parameters?.[code];
      const raw = chosen !== undefined ? chosen : declared?.default;
      if (typeof raw === 'number') return raw;
      if (raw && raw.size === 0) return raw.base;
      if (raw) throw new Error(`Параметр «${code}» размерный и не входит в скалярную формулу`);

      return undefined;
    };
  }

  private ruleIdOfCode(reference: CharacterReferenceService, code: string): string {
    return code;
  }

  private toNumber(value: number | DimensionalNumberValue): number {
    return typeof value === 'number' ? value : new DimensionalNumber(value).toNumber();
  }

  private maxLevelOf(cost: AbilityCost): number {
    switch (cost.kind) {
      case 'array':
        return cost.levels_cost.length;
      case 'progression':
        return cost.max_level;
      case 'parameter':
        return 1;
      case 'parameter_table':
        return 1;
      case 'parameter_sum_tables':
        return cost.max_level;
      case 'automatic':
        return 1;
    }
  }

  private levelCosts(cost: AbilityCost, resolveParameter?: (code: string) => number): number[] {
    return this.keywordExperience.levelCosts(cost, resolveParameter);
  }

  private totalCostAtLevel(cost: AbilityCost, level: number, resolveParameter?: (code: string) => number): number {
    return this.keywordExperience.totalCostAtLevel(cost, level, resolveParameter);
  }

  /**
   * Зона покупки способности по умолчанию: единственная покупаемая зона спека.
   * Мультизонная способность без зафиксированной зоны (старый черновик) — первой по порядку
   * объявления зон (обычно 'os'), чтобы не задваивать списание.
   */
  private purchasableZoneOf(spec: AbilitySpec): string | null {
    return this.keywordExperience.purchasableZoneOf(spec);
  }

  /**
   * Лестница «Владения оружием» (domain_ref 'weapon-family'): стоимость уровней экземпляра —
   * лестница выбранной семьи (правило weapon_family), а не заглушка зоны способности.
   * Null — не «Владение оружием» или семья не найдена.
   */
  private weaponFamilyCostOf(
    rule: Rule,
    ability: CharacterBuild['abilities'][number],
    reference: CharacterReferenceService,
  ): AbilityCost | null {
    if (rule.type !== 'ability') return null;
    const spec = rule.spec as AbilitySpec | undefined;
    if (!spec || spec.type === 'group') return null;
    if (spec.domain_ref !== 'weapon-family') return null;
    const ladder = this.weaponProficiency.weaponFamilyLadder(reference.rules(), ability.domainCode ?? ability.domain);
    if (!ladder) return null;

    return { kind: 'array', levels_cost: ladder };
  }

  /**
   * Лестница «Письменности»: алфавит [1], иероглифы [1,1,1] с kind выбранной карты script.
   * Свой текст без карты — как алфавит.
   */
  private scriptCostOf(
    rule: Rule,
    ability: CharacterBuild['abilities'][number],
    reference: CharacterReferenceService,
  ): AbilityCost | null {
    if (rule.type !== 'ability') return null;
    const spec = rule.spec as AbilitySpec | undefined;
    if (!spec || spec.type === 'group') return null;
    if (spec.domain_ref !== 'script') return null;
    const ladder = scriptLiteracyService.ladderForDomain(reference.rules(), ability.domainCode ?? ability.domain);
    if (!ladder) return null;

    return { kind: 'array', levels_cost: ladder };
  }

  /**
   * Опции словаря домена множественного навыка: правила ревизии типов, соответствующих domain_ref
   * (виды → type 'species', языки → type 'language'). Пусто — словаря нет, домен вводится текстом.
   */
  private domainOptionsOf(rules: Rule[], domainRef: string | null): { code: string; name: string }[] {
    if (!domainRef) return [];
    const staticOptions = DOMAIN_STATIC_OPTIONS[domainRef];
    if (this.checkResolution.isCommunicationCheckDomain(domainRef)) {
      const fromChecks = this.checkResolution.communicationCheckOptions(rules);
      if (fromChecks.length > 0) return fromChecks;
    }
    if (staticOptions) return staticOptions;
    const types = DOMAIN_REF_RULE_TYPES[domainRef];
    if (!types) return [];

    const matched = rules.filter((rule) => types.includes(rule.type));
    if (domainRef === 'language') {
      return languageRelatednessService.speakableOptions(matched);
    }

    return matched.map((rule) => ({ code: rule.code, name: rule.name }));
  }

  /**
   * Опции домена способности: для экземплярных улучшений (multiple + родитель) — экземпляры родителя
   * (домены, которые персонаж уже знает); иначе — словарь по domain_ref.
   */
  private instanceDomainOptions(
    rules: Rule[],
    build: CharacterBuild,
    spec: AbilitySpec,
    unlocks: Extract<Grant, { type: 'magic_study' }>[],
    learned: readonly MagicStudyLearned[],
    snapshot: CharacterSnapshot,
    ruleCode: string,
  ): { code: string; name: string }[] {
    if (spec.type === 'group') return [];
    if (spec.multiple === true && spec.parent_ability_code) {
      const parentRule = rules.find((rule) => rule.code === spec.parent_ability_code);
      if (!parentRule) return [];

      return build.abilities
        .filter((ability) => ability.ruleCode === parentRule.code && ability.domain != null)
        .map((ability) => ({ code: ability.domainCode ?? '', name: ability.domain ?? '' }));
    }

    if (spec.domain_ref === 'magic-path') {
      return this.magicPathDomainOptions(build, rules, spec, unlocks, learned, snapshot, ruleCode);
    }

    return this.domainOptionsOf(rules, spec.domain_ref ?? null);
  }

  /** Пути, которыми это заклинание сейчас можно изучить (грант + слот + требования + не покрыто включением). */
  private magicPathDomainOptions(
    build: CharacterBuild,
    rules: Rule[],
    spec: AbilitySpec,
    unlocks: Extract<Grant, { type: 'magic_study' }>[],
    learned: readonly MagicStudyLearned[],
    snapshot: CharacterSnapshot,
    ruleCode: string,
  ): { code: string; name: string }[] {
    const granted = this.magicStudyUnlock.grantedPathCodes(build.abilities, rules);
    const codes = this.magicStudyUnlock.openPathCodes(spec, unlocks, granted, learned, null, snapshot, rules, ruleCode);
    const options: { code: string; name: string }[] = [];
    const seen = new Set<string>();
    const evaluator = new RequirementEvaluator();
    const studyRequirements = this.studyLevelOneRequirements(spec);
    for (const code of codes) {
      if (this.magicStudyUnlock.knownOnPath(build.abilities, ruleCode, code, rules)) continue;
      const pathRule = rules.find((entry) => entry.code === code && entry.type === 'magic_path');
      if (!pathRule) continue;
      if (studyRequirements.length > 0 && !evaluator.evaluateAll(studyRequirements, snapshot, pathRule.code)) {
        continue;
      }
      this.pushPathOption(seen, options, rules, code);
    }

    return options;
  }

  private studyLevelOneRequirements(spec: AbilitySpec): Requirement[] {
    if (spec.type === 'group') return [];
    const parentRequirement: Requirement | null = spec.parent_ability_code
      ? { type: 'has_ability', ability_code: spec.parent_ability_code, min_level: 1 }
      : null;
    const levelOne = spec.requirements?.find((entry) => entry.level === 1)?.requirements ?? [];

    return parentRequirement ? [parentRequirement, ...levelOne] : levelOne;
  }

  private skipGrantPaid(
    build: CharacterBuild,
    rules: Rule[],
    unlocks: Extract<Grant, { type: 'magic_study' }>[],
    learned: readonly MagicStudyLearned[],
    snapshot?: CharacterSnapshot,
  ): (ability: CharacterAbility) => boolean {
    return (ability) => {
      const rule = rules.find((entry) => entry.code === ability.ruleCode);
      const spec = rule?.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
      if (!spec || spec.type === 'group') return false;

      return (
        this.magicStudyUnlock.paidCostOverride(
          spec,
          unlocks,
          learned,
          ability.domainCode ?? null,
          {
            ruleCode: ability.ruleCode,
            domainCode: ability.domainCode ?? null,
          },
          snapshot,
          ability.ruleCode,
        ) != null
      );
    };
  }

  private pushPathOption(
    seen: Set<string>,
    options: { code: string; name: string }[],
    rules: Rule[],
    pathCode: string,
  ): void {
    if (seen.has(pathCode)) return;
    const pathRule = rules.find((entry) => entry.code === pathCode && entry.type === 'magic_path');
    if (!pathRule) return;
    seen.add(pathRule.code);
    options.push({ code: pathRule.code, name: pathRule.name });
  }

  /**
   * Уровни навыков, полученных дарами-навыками особенностей (D100): активные гранты
   * `ability` (напр. «Общительный» даёт «Мастерство общения 2»). Код → уровень.
   */
  private giftedAbilityLevels(build: CharacterBuild, reference: CharacterReferenceService): Map<string, number> {
    const result = new Map<string, number>();
    this.forEachActiveGrant(build, reference, (grant) => {
      if (grant.type !== 'ability') return;
      const level = grant.level ?? 1;
      const current = result.get(grant.ability_code) ?? 0;
      if (level > current) result.set(grant.ability_code, level);
    });

    return result;
  }

  /**
   * Стоимость взятой способности по лестнице её зоны.
   */
  private ladderCostOf(
    build: CharacterBuild,
    ability: CharacterAbility,
    rule: Rule,
    spec: Exclude<AbilitySpec, { type: 'group' }>,
    reference: CharacterReferenceService,
    parameterAutoValues: Map<string, Record<string, DimensionalNumberValue>>,
    raceFixedBases: Map<string, DimensionalNumberValue>,
  ): number {
    const zoneCode = ability.zone ?? this.keywordExperience.purchasableZoneOf(spec);
    if (!zoneCode) return 0;
    const cost =
      this.scriptCostOf(rule, ability, reference) ??
      this.weaponFamilyCostOf(rule, ability, reference) ??
      spec.zones[zoneCode];
    if (!cost) return 0;

    return this.keywordExperience.totalCostAtLevel(cost, ability.level, (code) =>
      this.parameterCostValue(build, rule, spec, code, parameterAutoValues, raceFixedBases),
    );
  }

  /**
   * Взятые способности с признаками и ценой — для требования «опыт признаков».
   */
  private keywordAbilityRows(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    keywords: Keyword[],
  ): { keywords: string[]; cost: number }[] {
    const rules = reference.rules();
    const parameterAutoValues = this.racialAutomaticValues(build, reference, rules);
    const raceFixedBases = this.raceFixedBases(build, reference);
    const keywordCodeById = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const rows: { keywords: string[]; cost: number }[] = [];
    for (const ability of build.abilities) {
      if (ability.level < 1) continue;
      const rule = reference.ruleByCode(ability.ruleCode);
      const spec = rule?.spec as AbilitySpec | undefined;
      if (!rule || !spec || spec.type === 'group') continue;
      const cost = this.ladderCostOf(build, ability, rule, spec, reference, parameterAutoValues, raceFixedBases);
      if (cost <= 0) continue;
      rows.push({
        keywords: (rule.keywordIds ?? [])
          .map((keywordId) => keywordCodeById.get(keywordId))
          .filter((code): code is string => typeof code === 'string'),
        cost,
      });
    }

    return rows;
  }

  /**
   * Производные уровни способностей (D109): уровень из «опыта» = суммы стоимостей взятых
   * способностей с признаком source_keyword. Пример: «Ближний бой» — опыт ближнего боя (2/8/16).
   */
  private derivedAbilityLevels(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    keywords: Keyword[],
  ): Map<string, number> {
    const parameterAutoValues = this.racialAutomaticValues(build, reference, this.rulesOf(reference));
    const raceFixedBases = this.raceFixedBases(build, reference);

    const experienceOf = (sourceKeyword: string): number =>
      this.keywordExperience.experienceOf(
        sourceKeyword,
        build.abilities,
        reference.rules(),
        keywords,
        (ability, rule, spec) =>
          this.ladderCostOf(build, ability, rule, spec, reference, parameterAutoValues, raceFixedBases),
      );

    const result = new Map<string, number>();
    for (const rule of reference.rules()) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      const derived = spec.derived_level;
      if (!derived) continue;
      const experience = experienceOf(derived.source_keyword);
      const level = derived.thresholds.filter((threshold: number) => experience >= threshold).length;
      result.set(rule.code, level);
    }

    // Агрегаты «Развитие X» (D108): уровень по числу методов стоимости ≥ ступени (жадный спуск).
    for (const rule of reference.rules()) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec || spec.type === 'group') continue;
      const aggregate = spec.aggregate;
      if (!aggregate) continue;
      const level = this.aggregateLevelOf(build, reference, aggregate.method_keyword, aggregate.levels, keywords);
      result.set(rule.code, level);
    }

    return result;
  }

  /**
   * Уровень агрегата «Развитие X» (D108): уровень N достигнут, если для каждой ступени стоимости
   * 1..N есть `levels[N-1]` методов с признаком method_keyword стоимостью ≥ N, без пересечения.
   * Жадный набор снизу вверх: на каждом уровне берутся наименьшие доступные методы со стоимостью ≥ N.
   */
  private aggregateLevelOf(
    build: CharacterBuild,
    reference: CharacterReferenceService,
    methodKeyword: string,
    levels: number[],
    keywords: Keyword[],
  ): number {
    const methodId = keywords.find((keyword) => keyword.code === methodKeyword)?.id;
    if (methodId === undefined) return 0;

    const parameterAutoValues = this.racialAutomaticValues(build, reference, this.rulesOf(reference));
    const raceFixedBases = this.raceFixedBases(build, reference);
    const costs: number[] = [];
    for (const ability of build.abilities) {
      if (ability.level < 1) continue;
      const rule = reference.ruleByCode(ability.ruleCode);
      if (!rule) continue;
      if (!(rule.keywordIds ?? []).includes(methodId)) continue;
      const spec = rule.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
      if (!spec || spec.type === 'group') continue;
      if (spec.aggregate) continue; // агрегат сам не метод
      const zoneCode = ability.zone ?? this.purchasableZoneOf(spec);
      if (!zoneCode) continue;
      const cost = spec.zones[zoneCode];
      if (!cost) continue;
      costs.push(
        this.totalCostAtLevel(cost, ability.level, (code) =>
          this.parameterCostValue(build, rule, spec, code, parameterAutoValues, raceFixedBases),
        ),
      );
    }

    const available = [...costs].sort((a, b) => a - b);
    let level = 0;
    for (let tier = 1; tier <= levels.length; tier++) {
      const need = levels[tier - 1];
      if (need <= 0) {
        level = tier;
        continue;
      }
      const taken: number[] = [];
      for (let i = 0; i < available.length && taken.length < need; i++) {
        if (available[i] >= tier) taken.push(i);
      }
      if (taken.length < need) break;
      for (let i = taken.length - 1; i >= 0; i--) available.splice(taken[i], 1);
      level = tier;
    }

    return level;
  }

  /**
   * Значение параметра для стоимости параметрической цены: выбранное значение минус бесплатное
   * автоматическое значение расы (докупка сверх авто оплачивается; Аэрон: «Сопротивление магии 2»
   * бесплатно, X>2 докупается). Для не выбранной способности — дефолт спеки.
   * Для parameter_table возвращает число: стоимость по таблице, минус бесплатная ступень дара расы.
   */
  private parameterCostValue(
    build: CharacterBuild,
    rule: Rule,
    spec: AbilitySpec,
    code: string,
    autoValues: Map<string, Record<string, DimensionalNumberValue>>,
    raceFixedBases: Map<string, DimensionalNumberValue> = new Map(),
  ): number {
    if (spec.type === 'group') return 1;
    const chosen = build.abilities.find((ability) => ability.ruleCode === rule.code)?.parameters?.[code];
    const osCost = spec.zones?.os;
    if (osCost?.kind === 'parameter_table') {
      const grantCode = this.parameterGrantCode(spec);
      const raceFixed = grantCode === null ? null : (raceFixedBases.get(grantCode) ?? null);
      const fallback = raceFixed ?? spec.parameters?.find((p) => p.code === code)?.default;
      const value = chosen ?? fallback;
      const cost =
        value === undefined
          ? 0
          : (osCost.costs[
              new DimensionalNumber(typeof value === 'number' ? { base: value, size: 0 } : value).toString()
            ] ?? 0);
      if (raceFixed === null) return cost;

      const freeCost = osCost.costs[new DimensionalNumber(raceFixed).toString()] ?? 0;

      return Math.max(0, cost - freeCost);
    }

    const auto = this.toNumber(autoValues.get(rule.code)?.[code] ?? { base: 0, size: 0 });
    // Пул таблиц может стоять в любой покупаемой зоне (`os` у дара, `or` у «Физического развития»).
    const sumTables = Object.values(spec.zones ?? {}).find((cost) => cost?.kind === 'parameter_sum_tables');
    if (sumTables?.kind === 'parameter_sum_tables') {
      // Таблица цен пула: ключ — ступень параметра («4↓», «30»), а не число.
      // У automatic-дара расы (кристалл 4↓) его ступень бесплатна.
      const table = sumTables.tables[code] ?? {};
      const autoValue = autoValues.get(rule.code)?.[code];
      const fallback = spec.parameters?.find((p) => p.code === code)?.default;
      // Не заданный параметр у взятого дара остаётся на automatic-базе расы (кристалл 4↓).
      const value = chosen ?? autoValue ?? fallback;
      if (value === undefined) return 0;
      const label = new DimensionalNumber(typeof value === 'number' ? { base: value, size: 0 } : value).toString();
      const free = autoValue === undefined ? 0 : (table[new DimensionalNumber(autoValue).toString()] ?? 0);

      return Math.max(0, (table[label] ?? 0) - free);
    }
    if (chosen !== undefined) return Math.max(0, this.toNumber(chosen) - auto);

    const parameter = spec.parameters?.find((p) => p.code === code);
    if (parameter) return this.toNumber(parameter.default);

    return 1;
  }

  /** Тэги → семейства оружия с этим тэгом: вычисляются из предметов (proficiency_family_code + keywordIds). */
  private weaponFamilyTagsOf(reference: CharacterReferenceService, keywords: Keyword[]): Map<string, Set<string>> {
    const result = new Map<string, Set<string>>();

    for (const rule of reference.rules()) {
      if (rule.type !== 'item') continue;
      const spec = rule.spec as
        { proficiency_family_code?: string | null; weapon?: { weapon_profiles?: unknown[] } | null } | undefined;
      const familyCode = spec?.proficiency_family_code;
      if (!familyCode) continue;
      // Только оружие — не доспехи и не щиты.
      if (!spec?.weapon) continue;

      for (const keywordId of rule.keywordIds ?? []) {
        const kw = keywords.find((entry: Keyword) => entry.id === keywordId);
        if (!kw) continue;

        const set = result.get(kw.code) ?? new Set<string>();
        set.add(familyCode);
        result.set(kw.code, set);
      }
    }

    return result;
  }

  /**
   * Лучшее мастерство каждой семьи оружия: характеристика профиля, сдвинутая уровнем
   * владения. Семья без купленного уровня получает базовое мастерство — как в PHP.
   */
  private weaponMasteryValues(
    reference: CharacterReferenceService,
    levels: Map<string, number>,
    familyTags: Map<string, Set<string>>,
    characteristicValues: Map<string, DimensionalNumberValue>,
  ): Map<string, DimensionalNumberValue> {
    const profileValues: DimensionalNumberValue[] = [];
    for (const rule of reference.rules()) {
      const spec = rule.spec as { weapon_mastery?: { profiles?: string[] } } | undefined;
      if (!spec?.weapon_mastery?.profiles?.length) continue;
      const value = characteristicValues.get(rule.code);
      if (value) profileValues.push(value);
    }

    const families = new Set<string>(levels.keys());
    for (const tagged of familyTags.values()) {
      for (const familyCode of tagged) families.add(familyCode);
    }

    const result = new Map<string, DimensionalNumberValue>();
    for (const familyCode of families) {
      const level = levels.get(familyCode) ?? 0;
      let best: DimensionalNumberValue | null = null;
      for (const value of profileValues) {
        const mastery = CharacteristicNumber.from(value).modifyWith(level).value;
        if (best === null || new DimensionalNumber(mastery).compare(new DimensionalNumber(best)) > 0) {
          best = mastery;
        }
      }
      if (best !== null) result.set(familyCode, best);
    }

    return result;
  }

  spentInZone(ability: EditorAbility, zoneCode = 'os'): number {
    const zone = ability.zones.find((entry) => entry.zoneCode === zoneCode) ?? null;
    if (!zone) return 0;

    if (ability.multiple) {
      return ability.instances.reduce((sum, instance) => {
        const raw = zone.levelCosts.slice(0, instance.level).reduce((instanceSum, cost) => instanceSum + cost, 0);

        return sum + (instance.paidCost ?? raw);
      }, 0);
    }

    return zone.levelCosts.slice(ability.giftedLevel, ability.level).reduce((sum, cost) => sum + cost, 0);
  }

  costKind(ability: EditorAbility, zoneCode = 'os'): EditorAbilityZone['kind'] | null {
    return ability.zones.find((entry) => entry.zoneCode === zoneCode)?.kind ?? null;
  }

  spentInGroup(group: EditorAbilityGroup, zoneCode = 'os'): number {
    return group.members.reduce((sum, member) => sum + this.spentInZone(member, zoneCode), 0);
  }
}
