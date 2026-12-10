import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import type { InventoryBaseline } from '@/modules/Roleplay/Character/Dto/Editor/InventoryBaseline';
import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';
import type { CharacteristicPurchase } from '@/modules/Roleplay/Character/Dto/Editor/CharacteristicPurchase';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { ItemModifierSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierSpec';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { AbilityCost } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityCost';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import { characterEditorService } from '@/modules/Roleplay/Character/Service/Instance/characterEditorService';
import {
  ethnicityTreeService,
  itemModifierService,
  raceSpecService,
  scriptLiteracyService,
} from '@/modules/Roleplay/Rule/init';
import { weaponProficiencyService } from '@/modules/Roleplay/Character/Service/Instance/weaponProficiencyService';
import { racialInnateGearService } from '@/modules/Roleplay/Character/Service/Instance/racialInnateGearService';
import { grantedItemService } from '@/modules/Roleplay/Character/Service/GrantedItemService';
import { characterHandsService } from '@/modules/Roleplay/Character/Service/Instance/characterHandsService';
import { magicStudyUnlockService } from '@/modules/Roleplay/Character/Service/Instance/magicStudyUnlockService';
import { magicPathStudyCostService } from '@/modules/Roleplay/Character/Service/Instance/magicPathStudyCostService';
import { knowledgeInstanceService } from '@/modules/Roleplay/Character/Service/Instance/knowledgeInstanceService';
import { nativeLanguageService } from '@/modules/Roleplay/Character/Service/Instance/nativeLanguageService';
import { characterHeightService } from '@/modules/Roleplay/Character/Service/CharacterHeightService';
import { NATIVE_LANGUAGE_GIFTED_LEVEL } from '@/modules/Roleplay/Character/Constant/Language/NATIVE_LANGUAGE_GIFTED_LEVEL';
import { VLADENIE_YAZYKOM_ABILITY_CODE } from '@/modules/Roleplay/Rule/Constant/Ability/VLADENIE_YAZYKOM_ABILITY_CODE';

/**
 * Иммутабельные переходы выборов редактора (CharacterBuild). Компоненты не мутируют build
 * напрямую — переходы трассируются и тестируются (frontend-rules: апдейтеры глубоких объектов).
 */
export class CharacterBuildService {
  constructor(
    private readonly editor = characterEditorService,
    private readonly itemModifiers = itemModifierService,
    private readonly weaponProficiency = weaponProficiencyService,
    private readonly racialInnateGear = racialInnateGearService,
    private readonly magicStudyUnlock = magicStudyUnlockService,
    private readonly magicPathStudyCost = magicPathStudyCostService,
    private readonly knowledge = knowledgeInstanceService,
    private readonly nativeLanguage = nativeLanguageService,
    private readonly ethnicities = ethnicityTreeService,
    private readonly hands = characterHandsService,
    private readonly grantedItems = grantedItemService,
  ) {}

  /**
   * Устанавливает уровень способности (0 — убрать). Для не-multiple способностей. Если способность
   * входит в группу с selectLimit 1 (шкала-выбор), при взятии снимает остальные способности группы.
   *
   * Ограничения этапа «Личность» (options, считаются PersonalityTab из model.personality):
   * - wealthLocked: особенность богатства недоступна (взятие/снятие блокируется при edit — «только при создании»);
   * - featureLimit: лимит числа ol-особенностей (без богатства) не даёт взять новую сверх лимита.
   *
   * Зона покупки (options.zone, D111): для способностей с несколькими покупаемыми зонами (os+or)
   * фиксируется зона, из которой списывается стоимость (списывает только её buildBudgets).
   *
   * Множественные навыки (spec.multiple) этим методом не меняются — их экземпляры управляются
   * методами add/set/removeAbilityInstance (каждая запись = экземпляр со своим доменом и уровнем).
   */
  setAbilityLevel(
    build: CharacterBuild,
    ruleCode: string,
    level: number,
    rules: Rule[],
    options: {
      featureLimit?: number | null;
      wealthLocked?: boolean;
      wealthRuleIds?: ReadonlySet<string>;
      zone?: string;
      costShares?: CharacterAbility['costShares'];
    } = {},
  ): CharacterBuild {
    if (this.isMultipleRule(rules, ruleCode)) return build;
    if (level > 0) {
      const spec = this.abilitySpecOf(rules, ruleCode);
      if (
        spec &&
        spec.type !== 'group' &&
        spec.parent_knowledge_field &&
        !this.knowledge.hasFieldAtLeast(build.abilities, spec.parent_knowledge_field)
      ) {
        return build;
      }
      if (options.wealthLocked && options.wealthRuleIds?.has(ruleCode)) return build;
      if (options.featureLimit !== null && options.featureLimit !== undefined && this.isOlZoneRule(rules, ruleCode)) {
        const taken = new Set(
          build.abilities
            .filter(
              (ability) =>
                ability.level > 0 &&
                !options.wealthRuleIds?.has(ability.ruleCode) &&
                this.isOlZoneRule(rules, ability.ruleCode),
            )
            .map((ability) => ability.ruleCode),
        ).size;
        const alreadyTaken = build.abilities.some((ability) => ability.ruleCode === ruleCode && ability.level > 0);
        if (!alreadyTaken && taken >= options.featureLimit) return build;
      }
    }

    const others = build.abilities.filter((ability) => ability.ruleCode !== ruleCode);
    const existing = build.abilities.find((ability) => ability.ruleCode === ruleCode);
    const abilities =
      level > 0
        ? [
            ...others,
            {
              ruleCode,
              level,
              ...(existing?.parameters ? { parameters: existing.parameters } : {}),
              ...((options.zone ?? existing?.zone) ? { zone: options.zone ?? existing?.zone } : {}),
              ...((options.costShares ?? existing?.costShares)
                ? { costShares: options.costShares ?? existing?.costShares }
                : {}),
            },
          ]
        : others;

    return this.pruneStudy(
      { ...build, abilities: this.applyGroupSelectLimit(abilities, ruleCode, level, rules, build.abilities) },
      rules,
    );
  }

  /** Множественный навык ревизии (spec.multiple): экземпляры управляются dedicated-методами. */
  private isMultipleRule(rules: Rule[], ruleCode: string): boolean {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec = rule?.type === 'ability' ? (rule.spec as { multiple?: boolean } | undefined) : undefined;

    return spec?.multiple === true;
  }

  /** Добавляет экземпляр множественного навыка (новый домен, стартовый уровень 1). */
  addAbilityInstance(
    build: CharacterBuild,
    ruleCode: string,
    domain: string,
    rules: Rule[],
    options: {
      zone?: string;
      domainCode?: string | null;
      fieldCode?: string | null;
      slots?: CharacterAbility['slots'];
    } = {},
  ): CharacterBuild {
    const trimmed = domain.trim();
    if (!trimmed) return build;
    const fieldCode = options.fieldCode ?? null;
    const slots = options.slots;
    if (this.knowledge.isKnowledgeRule(ruleCode)) {
      if (!fieldCode || !this.knowledge.slotsFilled(fieldCode, slots)) return build;
      const candidate: CharacterAbility = {
        ruleCode,
        level: 1,
        domain: this.knowledge.label(fieldCode, slots),
        zone: options.zone,
        domainCode: options.domainCode,
        fieldCode,
        slots,
      };
      if (this.knowledge.hasDuplicate(build.abilities, candidate)) return build;

      return this.pruneStudy(
        {
          ...build,
          abilities: this.applyGroupSelectLimit([...build.abilities, candidate], ruleCode, 1, rules, build.abilities),
        },
        rules,
      );
    }
    if (build.abilities.some((ability) => ability.ruleCode === ruleCode && ability.domain === trimmed)) return build;
    // Экземплярное улучшение (multiple + родитель): домен должен быть у экземпляра родителя —
    // улучшение «Письменности» распространяется на конкретный язык, который уже известен.
    if (this.isInstanceImprovement(rules, ruleCode)) {
      const parentRuleId = this.parentRuleIdOf(rules, ruleCode);
      if (parentRuleId === null) return build;
      const parentInstance = build.abilities.find(
        (ability) =>
          ability.ruleCode === parentRuleId &&
          (ability.domain === trimmed ||
            this.magicStudyUnlock.pathCovers(rules, options.domainCode, ability.domainCode ?? null)),
      );
      if (!parentInstance) return build;
      const parentCode = parentRuleId;
      if (parentCode) {
        const requiredLevel = this.parentLevelRequiredFor(rules, ruleCode, parentCode);
        if (requiredLevel !== null && parentInstance.level < requiredLevel) return build;
      }
    }

    if (this.isStudyAbility(rules, ruleCode)) {
      const spec = this.abilitySpecOf(rules, ruleCode);
      if (!spec) return build;
      const unlocks = this.magicStudyUnlock.unlocksOf(build.abilities, rules);
      const learned = this.magicStudyUnlock.learnedEntries(build.abilities, rules);
      const granted = this.magicStudyUnlock.grantedPathCodes(build.abilities, rules);
      const domainCode = options.domainCode ?? null;
      const open = this.magicStudyUnlock.openPathCodes(
        spec,
        unlocks,
        granted,
        learned,
        null,
        undefined,
        rules,
        ruleCode,
      );
      if (domainCode && !open.includes(domainCode)) return build;
      if (!domainCode) return build;
      if (this.magicStudyUnlock.knownOnPath(build.abilities, ruleCode, domainCode, rules)) return build;
      if (!this.studyRequirementsMet(build, spec)) return build;
    }

    const abilities = [
      ...build.abilities,
      {
        ruleCode,
        level: 1,
        domain: trimmed,
        zone: options.zone,
        ...(options.domainCode !== undefined ? { domainCode: options.domainCode } : {}),
      },
    ];

    return this.pruneStudy(
      { ...build, abilities: this.applyGroupSelectLimit(abilities, ruleCode, 1, rules, build.abilities) },
      rules,
    );
  }

  /** Устанавливает уровень конкретного экземпляра (0 — снять экземпляр). */
  setAbilityInstanceLevel(
    build: CharacterBuild,
    ruleCode: string,
    domain: string,
    level: number,
    rules: Rule[],
    options: { zone?: string } = {},
  ): CharacterBuild {
    const existing = build.abilities.find((ability) => ability.ruleCode === ruleCode && ability.domain === domain);
    if (!existing) return build;
    if (level > 0 && level > this.maxInstanceLevelOf(rules, ruleCode, domain)) return build;

    if (level <= 0 && this.isStudyBound(build, rules, existing)) return build;
    if (
      existing.gifted &&
      existing.ruleCode === VLADENIE_YAZYKOM_ABILITY_CODE &&
      level < NATIVE_LANGUAGE_GIFTED_LEVEL
    ) {
      return build;
    }

    const others = build.abilities.filter((ability) => !(ability.ruleCode === ruleCode && ability.domain === domain));
    const abilities =
      level > 0
        ? [
            ...others,
            {
              ...existing,
              level,
              ...(options.zone && existing.zone !== options.zone ? { zone: options.zone } : {}),
            },
          ]
        : others;

    return this.pruneStudy({ ...build, abilities }, rules);
  }

  /**
   * Переименовывает домен экземпляра (свободный текст или выбор из словаря). Экземпляры-улучшения
   * с тем же доменом переименовываются каскадно (их привязка — по домену родителя).
   */
  setAbilityInstanceDomain(
    build: CharacterBuild,
    ruleCode: string,
    oldDomain: string,
    newDomain: string,
    options: { domainCode?: string | null } = {},
    rules: Rule[] = [],
  ): CharacterBuild {
    const trimmed = newDomain.trim();
    if (!trimmed || trimmed === oldDomain) return build;
    if (build.abilities.some((ability) => ability.ruleCode === ruleCode && ability.domain === trimmed)) return build;

    const cascadeRuleIds = new Set(this.instanceImprovementRuleIds(rules, ruleCode));

    return {
      ...build,
      abilities: build.abilities.map((ability) =>
        (ability.ruleCode === ruleCode || cascadeRuleIds.has(ability.ruleCode)) && ability.domain === oldDomain
          ? {
              ...ability,
              domain: trimmed,
              ...(options.domainCode !== undefined ? { domainCode: options.domainCode } : {}),
            }
          : ability,
      ),
    };
  }

  /** Удаляет экземпляр множественного навыка по домену; экземпляры-улучшения того же домена — каскадно. */
  removeAbilityInstance(
    build: CharacterBuild,
    ruleCode: string,
    domain: string,
    rules: Rule[] = [],
    options: { domainCode?: string | null } = {},
  ): CharacterBuild {
    const removedRuleIds = new Set([ruleCode, ...this.instanceImprovementRuleIds(rules, ruleCode)]);
    const domainKey = domain.trim();
    const domainCode = options.domainCode;
    const target = build.abilities.find((ability) => {
      if (ability.ruleCode !== ruleCode) return false;
      if ((ability.domain ?? '').trim() !== domainKey) return false;
      if (domainCode === undefined) return true;

      return (ability.domainCode ?? null) === (domainCode ?? null);
    });
    if (target && this.isStudyBound(build, rules, target)) return build;

    return this.pruneStudy(
      {
        ...build,
        abilities: build.abilities.filter((ability) => {
          if (!removedRuleIds.has(ability.ruleCode)) return true;
          const abilityDomain = (ability.domain ?? '').trim();
          if (abilityDomain !== domainKey) return true;
          if (domainCode === undefined) return false;

          return (ability.domainCode ?? null) !== (domainCode ?? null);
        }),
      },
      rules,
    );
  }

  /**
   * Устанавливает уровень владения семьёй оружия (блок «Владение оружием» в панели предмета).
   * Уровень 0 — снять владение; иначе — гарантированно создать экземпляр (если его нет) и выставить
   * целевой уровень (включая понижение до 1 — addAbilityInstance сам по себе no-op на существующем).
   */
  setWeaponMastery(
    build: CharacterBuild,
    masteryRuleCode: string,
    familyName: string,
    familyCode: string,
    level: number,
    rules: Rule[],
  ): CharacterBuild {
    if (level <= 0) {
      const existing = build.abilities.find(
        (ability) =>
          ability.ruleCode === masteryRuleCode && (ability.domain === familyName || ability.domainCode === familyCode),
      );
      if (existing?.gifted) {
        return this.setAbilityInstanceLevel(build, masteryRuleCode, existing.domain ?? familyName, 1, rules, {
          zone: 'or',
        });
      }

      return this.removeAbilityInstance(build, masteryRuleCode, familyName, rules);
    }
    const withInstance = this.addAbilityInstance(build, masteryRuleCode, familyName, rules, {
      zone: 'or',
      domainCode: familyCode,
    });

    return this.setAbilityInstanceLevel(withInstance, masteryRuleCode, familyName, level, rules, { zone: 'or' });
  }

  /**
   * Устанавливает домен одиночной способности (domain_ref без multiple). Если записи нет —
   * способность получена даром (D100): материализует запись с флагом gifted (уровень 1 из гранта,
   * бюджет не списывается). Пустое значение: gifted-запись удаляется, у купленной домен сбрасывается.
   */
  setAbilityDomain(
    build: CharacterBuild,
    ruleCode: string,
    domain: string,
    options: { domainCode?: string | null } = {},
  ): CharacterBuild {
    const trimmed = domain.trim();
    const existing = build.abilities.find((ability) => ability.ruleCode === ruleCode);

    if (!trimmed) {
      if (!existing) return build;
      if (existing.gifted) {
        return { ...build, abilities: build.abilities.filter((ability) => ability.ruleCode !== ruleCode) };
      }

      return {
        ...build,
        abilities: build.abilities.map((ability) => {
          if (ability.ruleCode !== ruleCode) return ability;
          const next = { ...ability };
          delete next.domain;
          delete next.domainCode;

          return next;
        }),
      };
    }

    if (existing) {
      return {
        ...build,
        abilities: build.abilities.map((ability) =>
          ability.ruleCode === ruleCode
            ? {
                ...ability,
                domain: trimmed,
                ...(options.domainCode !== undefined ? { domainCode: options.domainCode } : {}),
              }
            : ability,
        ),
      };
    }

    return {
      ...build,
      abilities: [
        ...build.abilities,
        {
          ruleCode,
          level: 1,
          domain: trimmed,
          gifted: true,
          ...(options.domainCode !== undefined ? { domainCode: options.domainCode } : {}),
        },
      ],
    };
  }

  /** Экземплярное улучшение (multiple с родителем): привязка к конкретному экземпляру родителя. */
  private isInstanceImprovement(rules: Rule[], ruleCode: string): boolean {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec =
      rule?.type === 'ability'
        ? (rule.spec as { multiple?: boolean; parent_ability_code?: string | null } | undefined)
        : undefined;

    return spec?.multiple === true && spec.parent_ability_code != null;
  }

  /** ruleCode родительского правила экземплярного улучшения (null — не улучшение/родитель не найден). */
  private parentRuleIdOf(rules: Rule[], ruleCode: string): string | null {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec =
      rule?.type === 'ability' ? (rule.spec as { parent_ability_code?: string | null } | undefined) : undefined;
    const parentCode = spec?.parent_ability_code;
    if (!parentCode) return null;

    return rules.find((entry) => entry.code === parentCode)?.code ?? null;
  }

  /** ruleCode экземплярных улучшений правила (multiple с parent_ability_code == code правила). */
  private instanceImprovementRuleIds(rules: Rule[], ruleCode: string): string[] {
    const rule = rules.find((entry) => entry.code === ruleCode);
    if (!rule) return [];

    return rules
      .filter((entry) => {
        if (entry.type !== 'ability') return false;
        const spec = entry.spec as { multiple?: boolean; parent_ability_code?: string | null } | undefined;

        return spec?.multiple === true && spec.parent_ability_code === rule.code;
      })
      .map((entry) => entry.code);
  }

  /**
   * Минимальный требуемый уровень родителя для взятия 1-го уровня экземплярного улучшения:
   * максимум min_level по has_ability-требованиям уровня 1, ссылающимся на родителя
   * (синтез родителя по D114 даёт минимум 1). Пример: Грамотность → язык уровня 2.
   */
  private parentLevelRequiredFor(rules: Rule[], ruleCode: string, parentCode: string): number | null {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec =
      rule?.type === 'ability'
        ? (rule.spec as { requirements?: { level: number; requirements: unknown[] }[] } | undefined)
        : undefined;
    const levelOne = spec?.requirements?.find((entry) => entry.level === 1);
    if (!levelOne) return 1;

    let max = 1;
    for (const requirement of levelOne.requirements) {
      const candidate = requirement as { type?: string; ability_code?: string; min_level?: number };
      if (candidate.type === 'has_ability' && candidate.ability_code === parentCode) {
        max = Math.max(max, candidate.min_level ?? 1);
      }
    }

    return max;
  }

  /** Максимальный уровень экземпляра множественного навыка (по покупаемым зонам спека). */
  private maxInstanceLevelOf(rules: Rule[], ruleCode: string, domain?: string): number {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec =
      rule?.type === 'ability'
        ? (rule.spec as { zones?: Partial<Record<string, AbilityCost>>; domain_ref?: string | null } | undefined)
        : undefined;
    // «Владение оружием»: максимум экземпляра = длина лестницы выбранной семьи.
    if (spec?.domain_ref === 'weapon-family') {
      return this.weaponProficiency.weaponFamilyLadder(rules, domain)?.length ?? 1;
    }
    if (spec?.domain_ref === 'script') {
      return scriptLiteracyService.ladderForDomain(rules, domain)?.length ?? 1;
    }
    let max = 1;
    for (const cost of Object.values(spec?.zones ?? {})) {
      if (!cost || cost.kind === 'automatic') continue;
      const zoneMax =
        cost.kind === 'array' ? cost.levels_cost.length : cost.kind === 'progression' ? cost.max_level : 1;
      if (zoneMax > max) max = zoneMax;
    }

    return max;
  }

  /** Правило — способность с зоной цен `ol` (особенность личности). */
  private isOlZoneRule(rules: Rule[], ruleCode: string): boolean {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec =
      rule?.type === 'ability'
        ? (rule.spec as { type?: string; zones?: Record<string, unknown> } | undefined)
        : undefined;

    return spec !== undefined && spec.type !== 'group' && spec.zones?.['ol'] !== undefined;
  }

  /** Заменяет покупки характеристик. */
  setPurchases(build: CharacterBuild, characteristicPurchases: CharacteristicPurchase[]): CharacterBuild {
    return { ...build, characteristicPurchases };
  }

  /**
   * Устанавливает значение параметра покупки. X === 0 и остальные параметры тоже 0 — способность снята.
   * Для parameter_sum_tables уровень = сумма параметров (потолок пула), иначе уровень 1.
   */
  setAbilityParameter(
    build: CharacterBuild,
    ruleCode: string,
    code: string,
    value: number | DimensionalNumberValue,
    rules: Rule[],
    options: { zone?: string; costShares?: CharacterAbility['costShares'] } = {},
  ): CharacterBuild {
    const others = build.abilities.filter((ability) => ability.ruleCode !== ruleCode);
    const existing = build.abilities.find((ability) => ability.ruleCode === ruleCode);
    // Сохраняем зону и намерение оплаты во всех ветках (включая parameter_sum_tables).
    const shareFields = (): { zone?: string; costShares?: CharacterAbility['costShares'] } => ({
      ...((options.zone ?? existing?.zone) ? { zone: options.zone ?? existing?.zone } : {}),
      ...((options.costShares ?? existing?.costShares)
        ? { costShares: options.costShares ?? existing?.costShares }
        : {}),
    });
    const nextValue = typeof value === 'number' ? { base: value, size: 0 } : { ...value };
    const parameters = {
      ...existing?.parameters,
      [code]: nextValue,
    };

    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec = rule?.type === 'ability' ? (rule.spec as AbilitySpec | undefined) : undefined;
    const zones = spec && spec.type !== 'group' ? spec.zones : undefined;
    const purchaseCost = zones
      ? (Object.values(zones).find((cost) => cost && cost.kind !== 'automatic') ?? undefined)
      : undefined;

    if (purchaseCost?.kind === 'parameter_sum_tables') {
      // Размерный параметр (мощь кристалла 4↓) остаётся парой база/размер: приведение
      // к целому превратило бы 4↓ (2) в 4 и завысило мощь.
      if (typeof value === 'number' && value === 0) {
        const without = { ...existing?.parameters };
        delete without[code];
        const rest = Object.keys(purchaseCost.tables).reduce(
          (sum, parameterCode) => sum + this.numericOf(without, parameterCode),
          0,
        );
        if (rest <= 0) return { ...build, abilities: others };

        return { ...build, abilities: [...others, { ruleCode, level: rest, parameters: without, ...shareFields() }] };
      }

      const parameter =
        spec && spec.type !== 'group' ? spec.parameters?.find((entry) => entry.code === code) : undefined;
      const candidate = typeof value === 'number' ? { base: value, size: 0 } : { ...value };
      const clamped = this.clampDimensional(candidate, parameter);
      // Пул ограничен max_level (Физическое развитие: 9 пунктов): скалярный параметр
      // сжимается до остатка; размерный (мощь кристалла) ограничен своими min/max.
      if (clamped.size === 0) {
        const othersSum = Object.keys(purchaseCost.tables)
          .filter((parameterCode) => parameterCode !== code)
          .reduce((sum, parameterCode) => sum + this.numericOf(parameters, parameterCode), 0);
        const limit = Math.max(0, purchaseCost.max_level - othersSum);
        if (clamped.base > limit) clamped.base = limit;
      }
      parameters[code] = clamped;

      const level = Object.keys(purchaseCost.tables).reduce(
        (sum, parameterCode) => sum + this.numericOf(parameters, parameterCode),
        0,
      );
      if (level <= 0) return { ...build, abilities: others };

      const abilities = [...others, { ruleCode, level, parameters, ...shareFields() }];

      return { ...build, abilities: this.applyGroupSelectLimit(abilities, ruleCode, 1, rules, build.abilities) };
    }

    const numeric = typeof value === 'number' ? value : value.base;
    if (numeric === 0) return { ...build, abilities: others };

    const abilities = [...others, { ruleCode, level: 1, parameters, ...shareFields() }];

    return { ...build, abilities: this.applyGroupSelectLimit(abilities, ruleCode, 1, rules, build.abilities) };
  }

  /**
   * Покупка предмета на шаге «Инвентарь» (R1/R4–R6): списывает базовую цену × qty.
   * Снаряжение (оружие/щит/доспех) — всегда новые строки qty 1 без модификаторов.
   * Стекуемые (зелья, товары) — суммируют quantity по ruleCode. Модификаторы при покупке игнорируются.
   * Предмет без цены или innate (R5) — no-op.
   */
  buyItem(
    build: CharacterBuild,
    ruleCode: string,
    quantity: number,
    rules: Rule[],
    keywords: Keyword[] = [],
    _modifierRuleIds: readonly string[] = [],
    chargesMoney = true,
  ): CharacterBuild {
    const cost = this.itemCostOf(ruleCode, rules, keywords, []);
    if (cost === null || quantity <= 0) return build;

    if (this.isInstancedRule(ruleCode, rules)) {
      const inventory = [...build.inventory];
      let nextId = inventory.reduce((max, item) => Math.max(max, item.id), 0) + 1;
      for (let i = 0; i < quantity; i += 1) {
        inventory.push({ id: nextId, ruleCode, quantity: 1, equipped: false, modifierRuleCodes: [] });
        nextId += 1;
      }

      return { ...build, inventory, money: this.cashAfter(build.money, -cost * quantity, chargesMoney) };
    }

    const inventory = build.inventory.map((item) =>
      item.ruleCode === ruleCode ? { ...item, quantity: item.quantity + quantity } : item,
    );
    if (!inventory.some((item) => item.ruleCode === ruleCode)) {
      const nextId = build.inventory.reduce((max, item) => Math.max(max, item.id), 0) + 1;
      inventory.push({ id: nextId, ruleCode, quantity, equipped: false, modifierRuleCodes: [] });
    }

    return { ...build, inventory, money: this.cashAfter(build.money, -cost * quantity, chargesMoney) };
  }

  /**
   * Отмена покупки (R2): возвращает деньги и уменьшает количество ТОЛЬКО сверх базовой линии.
   * Снаряжение — снимает последние добавленные экземпляры (каждый со своей текущей ценой).
   * Стекуемые — уменьшают quantity той же ruleCode.
   */
  cancelItemPurchase(
    build: CharacterBuild,
    baseline: InventoryBaseline | null | undefined,
    ruleCode: string,
    quantity: number,
    rules: Rule[],
    keywords: Keyword[] = [],
    _modifierRuleIds: readonly string[] = [],
    chargesMoney = true,
  ): CharacterBuild {
    if (!baseline || quantity <= 0) return build;

    if (this.isInstancedRule(ruleCode, rules)) {
      const baselineIds = new Set(
        baseline.inventory.filter((entry) => entry.ruleCode === ruleCode).map((entry) => entry.id),
      );
      const extras = build.inventory.filter((entry) => entry.ruleCode === ruleCode && !baselineIds.has(entry.id));
      const amount = Math.min(quantity, extras.length);
      if (amount <= 0) return build;

      const removed = extras.slice(-amount);
      const removedIds = new Set(removed.map((entry) => entry.id));
      let refund = 0;
      for (const entry of removed) {
        const cost = this.itemCostOf(ruleCode, rules, keywords, this.normalizedMods(entry.modifierRuleCodes));
        if (cost === null) return build;
        refund += cost;
      }

      return {
        ...build,
        inventory: build.inventory.filter((entry) => !removedIds.has(entry.id)),
        money: this.cashAfter(build.money, refund, chargesMoney),
      };
    }

    const cost = this.itemCostOf(ruleCode, rules, keywords, []);
    if (cost === null) return build;

    const item = build.inventory.find((entry) => entry.ruleCode === ruleCode);
    if (!item) return build;

    const baselineQuantity = baseline.inventory
      .filter((entry) => entry.ruleCode === ruleCode)
      .reduce((sum, entry) => sum + entry.quantity, 0);
    const removable = Math.max(0, item.quantity - baselineQuantity);
    const amount = Math.min(quantity, removable);
    if (amount <= 0) return build;

    const inventory =
      item.quantity - amount === 0
        ? build.inventory.filter((entry) => entry.id !== item.id)
        : build.inventory.map((entry) =>
            entry.id === item.id ? { ...entry, quantity: entry.quantity - amount } : entry,
          );

    return { ...build, inventory, money: this.cashAfter(build.money, cost * amount, chargesMoney) };
  }

  /**
   * Отмена одного экземпляра снаряжения по id строки (не трогает базовую линию).
   */
  cancelItemInstance(
    build: CharacterBuild,
    baseline: InventoryBaseline | null | undefined,
    itemId: number,
    rules: Rule[],
    keywords: Keyword[] = [],
    chargesMoney = true,
  ): CharacterBuild {
    if (!baseline) return build;
    const item = build.inventory.find((entry) => entry.id === itemId);
    if (!item?.ruleCode) return build;
    if (baseline.inventory.some((entry) => entry.id === itemId)) return build;

    const cost = this.itemCostOf(item.ruleCode, rules, keywords, this.normalizedMods(item.modifierRuleCodes));
    if (cost === null) return build;

    return {
      ...build,
      inventory: build.inventory.filter((entry) => entry.id !== itemId),
      money: this.cashAfter(build.money, cost, chargesMoney),
    };
  }

  /**
   * Сменить модификаторы у экземпляра снаряжения (та же строка, доплата/возврат = разница цен).
   * Exclusive-типы вытесняют другой модификатор того же типа. Стекуемые предметы — no-op.
   */
  applyItemModifiers(
    build: CharacterBuild,
    itemId: number,
    modifierRuleCodes: readonly string[],
    rules: Rule[],
    keywords: Keyword[] = [],
    chargesMoney = true,
  ): CharacterBuild {
    const source = build.inventory.find((item) => item.id === itemId);
    if (!source?.ruleCode || source.quantity < 1) return build;
    if (!this.isInstancedRule(source.ruleCode, rules)) return build;

    const newMods = this.constrainExclusive(this.normalizedMods(modifierRuleCodes), rules);
    const oldMods = this.normalizedMods(source.modifierRuleCodes);
    if (
      this.itemModifiers.identityKey(source.ruleCode, oldMods) ===
      this.itemModifiers.identityKey(source.ruleCode, newMods)
    ) {
      return build;
    }
    if (!this.modifiersApplicable(source.ruleCode, rules, keywords, newMods)) return build;

    const oldCost = this.itemCostOf(source.ruleCode, rules, keywords, oldMods);
    const newCost = this.itemCostOf(source.ruleCode, rules, keywords, newMods);
    if (oldCost === null || newCost === null) return build;

    const inventory = build.inventory.map((item) =>
      item.id === itemId ? { ...item, modifierRuleCodes: newMods } : item,
    );

    return { ...build, inventory, money: this.cashAfter(build.money, -(newCost - oldCost), chargesMoney) };
  }

  /** Тумблер экипировки предмета: слоты рук, innate не снимается. */
  toggleItemEquipped(build: CharacterBuild, itemId: number, rules: Rule[] = []): CharacterBuild {
    const target = build.inventory.find((item) => item.id === itemId);
    if (!target) return build;
    const inventory = this.hands.withSetEquipped(build.inventory, itemId, !target.equipped, rules);
    if (inventory === build.inventory) return build;

    return { ...build, inventory };
  }

  /** Число слотов рук на предмете (в диапазоне min–max спеки). */
  setItemOccupyHands(build: CharacterBuild, itemId: number, occupyHands: number, rules: Rule[] = []): CharacterBuild {
    const inventory = this.hands.withOccupyHands(build.inventory, itemId, occupyHands, rules);
    if (inventory === build.inventory) return build;

    return { ...build, inventory };
  }

  /**
   * Поля `payload` экземпляра (Объём, записи заклинаний). Ключи, которых нет в патче, остаются;
   * значение `undefined` убирает ключ. Сервер заново проверяет состав записей и Объём.
   */
  setItemPayload(build: CharacterBuild, itemId: number, patch: Record<string, unknown>): CharacterBuild {
    const target = build.inventory.find((item) => item.id === itemId);
    if (!target) return build;

    const payload: Record<string, unknown> = { ...(target.payload ?? {}) };
    let changed = false;
    for (const [key, value] of Object.entries(patch)) {
      if (value === undefined) {
        if (key in payload) {
          delete payload[key];
          changed = true;
        }
        continue;
      }
      if (JSON.stringify(payload[key]) === JSON.stringify(value)) continue;
      payload[key] = value;
      changed = true;
    }

    if (!changed) return build;

    return { ...build, inventory: build.inventory.map((item) => (item.id === itemId ? { ...item, payload } : item)) };
  }

  /** Сброс инвентаря к базовой линии (R2): копия снапшота, деньги восстанавливаются. */
  resetInventory(
    build: CharacterBuild,
    baseline: InventoryBaseline | null | undefined,
    rules: Rule[] = [],
  ): CharacterBuild {
    if (!baseline) return build;

    return this.applyInnateGear(
      { ...build, inventory: baseline.inventory.map((item) => ({ ...item })), money: baseline.money },
      rules,
    );
  }

  /** Без лимита денег (НПС) закупка не трогает наличные. */
  private cashAfter(money: number, delta: number, chargesMoney: boolean): number {
    return chargesMoney ? money + delta : money;
  }

  /** Цена предмета в гм с учётом модификаторов; null для не-предметов, innate и без cost_gm (R5). */
  private itemCostOf(
    ruleCode: string,
    rules: Rule[],
    keywords: Keyword[],
    modifierRuleCodes: readonly string[],
  ): number | null {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec = rule?.type === 'item' ? (rule.spec as ItemSpec | undefined) : undefined;
    if (!rule || !spec || spec.innate || spec.cost_gm === null || spec.cost_gm === undefined) return null;

    const codes = this.itemKeywordCodes(rule, keywords);
    const modifiers = modifierRuleCodes
      .map((id) => rules.find((entry) => entry.code === id))
      .filter((entry): entry is Rule => entry !== undefined);

    return this.itemModifiers.applyStack(spec, modifiers, codes).cost;
  }

  private modifiersApplicable(
    ruleCode: string,
    rules: Rule[],
    keywords: Keyword[],
    modifierRuleCodes: readonly string[],
  ): boolean {
    const rule = rules.find((entry) => entry.code === ruleCode);
    if (!rule) return false;
    const codes = this.itemKeywordCodes(rule, keywords);
    const modifiers = modifierRuleCodes
      .map((id) => rules.find((entry) => entry.code === id))
      .filter((entry): entry is Rule => entry !== undefined);
    const effective = this.itemModifiers.effectiveKeywordCodes(codes, modifiers);
    for (const modifier of modifiers) {
      if (modifier.type !== 'item_modifier') return false;
      const spec = modifier.spec as ItemModifierSpec | undefined;
      if (!this.itemModifiers.isApplicable(spec?.applies, effective)) return false;
    }

    return true;
  }

  private itemKeywordCodes(rule: Rule, keywords: Keyword[]): string[] {
    const byId = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));

    return (rule.keywordIds ?? []).map((id) => byId.get(id)).filter((code): code is string => Boolean(code));
  }

  private normalizedMods(modifierRuleCodes: readonly string[] | undefined): string[] {
    return [...(modifierRuleCodes ?? [])].filter((id) => id.length > 0).sort();
  }

  private isInstancedRule(ruleCode: string, rules: Rule[]): boolean {
    const rule = rules.find((entry) => entry.code === ruleCode);
    const spec = rule?.type === 'item' ? (rule.spec as ItemSpec | undefined) : undefined;

    return Boolean(spec?.weapon || spec?.armor || spec?.shield);
  }

  private constrainExclusive(modifierRuleCodes: readonly string[], rules: Rule[]): string[] {
    let selected: string[] = [];
    for (const id of modifierRuleCodes) {
      if (selected.includes(id)) continue;
      selected = this.itemModifiers.toggleSelection(selected, id, rules);
    }

    return this.normalizedMods(selected);
  }

  /**
   * Активные источники дополнительных бюджетов для расы. Вычисляются только из правил:
   * `config`/`keywords` не нужны ни при смене расы, ни при загрузке версии.
   */
  private activeExtraShares(
    raceRuleCode: string | null,
    rules: Rule[],
  ): {
    sources: Map<string, Set<string>>;
    access: Map<string, Set<string>>;
    extensions: Set<string>;
    capped: Set<string>;
  } {
    const sources = new Map<string, Set<string>>();
    const access = new Map<string, Set<string>>();
    const extensions = new Set<string>();
    const capped = new Set<string>();
    if (!raceRuleCode) return { sources, access, extensions, capped };

    const rule = rules.find((entry) => entry.code === raceRuleCode);
    if (!rule) return { sources, access, extensions, capped };
    const spec =
      rule.type === 'race' || rule.type === 'species'
        ? (rule.spec as { abilities?: RaceAbilityRef[]; parent_race_code?: string | null } | undefined)
        : undefined;
    if (!spec) return { sources, access, extensions, capped };

    const byCode = new Map(rules.map((entry) => [entry.code, entry]));
    const start = rule.type === 'species' ? raceRuleCode : (spec.parent_race_code ?? null);
    const refs: RaceAbilityRef[] = [
      ...(rule.type === 'race' ? (spec.abilities ?? []) : []),
      ...raceSpecService.collectInheritedAbilities(start, byCode),
    ];

    for (const ref of refs) {
      if (ref.parameters && Object.keys(ref.parameters).length > 0) capped.add(ref.ability_code);
      const abilityRule = byCode.get(ref.ability_code);
      if (abilityRule?.type !== 'ability') continue;
      const abilitySpec = abilityRule.spec as AbilitySpec | undefined;
      if (!abilitySpec || abilitySpec.type === 'group') continue;

      const budget = abilitySpec.granted_budget;
      if (budget) {
        const zoneSources = sources.get(budget.zone_code) ?? new Set<string>();
        zoneSources.add(abilityRule.code);
        sources.set(budget.zone_code, zoneSources);
        const zoneAccess = access.get(budget.zone_code) ?? new Set<string>();
        for (const code of budget.access) zoneAccess.add(code);
        access.set(budget.zone_code, zoneAccess);
      }
      for (const entry of abilitySpec.grants ?? []) {
        for (const grant of entry.grants) {
          if (grant.type !== 'purchase_extension') continue;
          extensions.add(`${grant.ability_code}|${grant.parameter_code}|${grant.zone_code}|${abilityRule.code}`);
        }
      }
    }

    return { sources, access, extensions, capped };
  }

  /** Покупка с неактивным взносом дополнительного бюджета не переносится на новую расу/версию. */
  private sharesAreActive(
    ability: CharacterAbility,
    active: ReturnType<CharacterBuildService['activeExtraShares']>,
    rules: Rule[],
  ): boolean {
    for (const share of ability.costShares ?? []) {
      if (!share.ruleCode) continue;
      if (!active.sources.get(share.zoneCode)?.has(share.ruleCode)) return false;
      if (!active.access.get(share.zoneCode)?.has(ability.ruleCode)) return false;
      if (!active.capped.has(ability.ruleCode)) continue;

      const abilitySpec = this.abilitySpecOf(rules, ability.ruleCode);
      const purchaseCost =
        abilitySpec && abilitySpec.type !== 'group'
          ? Object.values(abilitySpec.zones).find((cost) => cost && cost.kind === 'parameter')
          : undefined;
      const parameterCode = purchaseCost?.kind === 'parameter' ? purchaseCost.parameter_code : undefined;
      if (!parameterCode) continue;
      if (!active.extensions.has(`${ability.ruleCode}|${parameterCode}|${share.zoneCode}|${share.ruleCode}`))
        return false;
    }

    return true;
  }

  /**
   * Смена расы (ТР §7: изменение ранее сделанного выбора). Сбрасывает покупки характеристик
   * (привязаны к расовому профилю) и способности, ставшие недоступными (не расовые и не
   * удовлетворяют требования уровня). Дар (`gift` — «Ядро X»/«Кристалл X») без ссылки новой
   * расы снимается, даже если правило живое: без ссылки расы он нелегален. Выданный даром
   * предмет уходит следом — у него не остаётся донора. Покупки с неактивным взносом
   * дополнительного бюджета тоже снимаются.
   */
  applyRace(
    build: CharacterBuild,
    raceRuleCode: string | null,
    rules: Rule[],
    config: CharacterCreationConfig,
    keywords: Keyword[],
  ): CharacterBuild {
    const range = characterHeightService.range(rules, raceRuleCode);
    const currentHeight = characterHeightService.choice(build.height);
    const height =
      currentHeight !== null && characterHeightService.contains(range, currentHeight) ? currentHeight : range.avg;
    const withNewRace: CharacterBuild = {
      ...build,
      raceRuleCode,
      height,
      characteristicPurchases: this.purchasesOf(build, raceRuleCode, rules),
    };
    const model = this.editor.build(withNewRace, rules, config, keywords);
    const active = this.activeExtraShares(raceRuleCode, rules);
    const abilityByRuleId = new Map(model.abilities.map((ability) => [ability.ruleCode, ability]));
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const keywordCodes = new Map(keywords.map((keyword) => [keyword.id, keyword.code]));
    const allowedGifts = new Set(
      raceSpecService.referencedAbilities(raceRuleCode, byCode).map((ref) => ref.ability_code),
    );
    const unavailableGift = (ruleCode: string): boolean => {
      const rule = byCode.get(ruleCode);
      if (!rule || allowedGifts.has(rule.code)) return false;

      return (rule.keywordIds ?? []).some((id) => keywordCodes.get(id) === 'gift');
    };

    // Способность остаётся, если доступна в новой расе (automatic или требования выполнены) и
    // каждое выбранное значение параметра «X» лежит в её диапазоне. Активный взнос с продлением
    // снимает расовый потолок: в этом случае предел берётся из карточки правила.
    const compatible = (ability: CharacterBuild['abilities'][number]): boolean => {
      if (!this.sharesAreActive(ability, active, rules)) return false;
      if (unavailableGift(ability.ruleCode)) return false;
      const editor = abilityByRuleId.get(ability.ruleCode);
      if (!editor || !(editor.automatic || editor.levels[0]?.met)) return false;

      for (const parameter of editor.parameters) {
        const raw = ability.parameters?.[parameter.code];
        if (raw === undefined) continue;
        const value = new DimensionalNumber(typeof raw === 'number' ? { base: raw, size: 0 } : raw);
        const extended = (ability.costShares ?? []).some(
          (share) =>
            share.ruleCode !== undefined &&
            active.sources.get(share.zoneCode)?.has(share.ruleCode) === true &&
            active.access.get(share.zoneCode)?.has(ability.ruleCode) === true &&
            active.extensions.has(`${ability.ruleCode}|${parameter.code}|${share.zoneCode}|${share.ruleCode}`),
        );
        const limit = extended ? parameter.unrestrictedMax : parameter.max;

        if (value.compare(new DimensionalNumber(parameter.min)) < 0) return false;
        if (value.compare(new DimensionalNumber(limit)) > 0) return false;
      }

      return true;
    };

    return this.applyInnateGear({ ...withNewRace, abilities: build.abilities.filter(compatible) }, rules);
  }

  /**
   * Восстановление выборов из версии (edit, copy-on-write). Покупки характеристик реконструируются
   * по совпадению базы с лестницей расы; несовпавшая база откатывается к минимуму (прототип).
   */
  fromVersion(version: CharacterVersion, spaceId: number, rules: Rule[]): CharacterBuild {
    const active = this.activeExtraShares(version.raceRuleCode, rules);

    return this.applyInnateGear(
      {
        name: version.name,
        shortDescription: version.shortDescription,
        fullDescription: version.fullDescription,
        spaceId,
        spaceCode: version.spaceCode,
        rulesRevision: version.rulesRevision,
        raceRuleCode: version.raceRuleCode,
        characteristicPurchases: version.characteristicPurchases ?? this.purchasesFromVersion(version, rules),
        abilities: version.abilities
          .filter((ability) => this.sharesAreActive(ability, active, rules))
          .map((ability) => ({ ...ability })),
        resources: version.resources,
        inventory: version.inventory.map((item) => ({
          ...item,
          ruleCode: this.canonicalRuleCode(item.ruleCode, rules),
          modifierRuleCodes: item.modifierRuleCodes?.map((code) => this.canonicalRuleCode(code, rules) ?? code),
        })),
        states: version.states,
        money: version.money,
        ageYears: version.ageYears ?? null,
        height: version.height ?? null,
        appearance: version.appearance ?? null,
        olTotal: version.points.olTotal,
        ethnicityCode: version.ethnicityCode ?? null,
        ethnicityText: version.ethnicityText ?? null,
        nativeLanguageCode: version.nativeLanguageCode ?? null,
        nativeLanguageText: version.nativeLanguageText ?? null,
      },
      rules,
    );
  }

  private canonicalRuleCode(code: string | null, rules: Rule[]): string | null {
    if (code === null) return null;
    const rule = rules.find((entry) => entry.code === code);

    return rule?.code ?? code;
  }

  private purchasesFromVersion(version: CharacterVersion, rules: Rule[]): CharacteristicPurchase[] {
    const raceRule = version.raceRuleCode === null ? null : rules.find((rule) => rule.code === version.raceRuleCode);
    const spec = raceRule?.type === 'race' ? (raceRule.spec as RaceSpec | undefined) : undefined;
    if (!spec) return [];

    const result: CharacteristicPurchase[] = [];
    for (const characteristic of spec.characteristics ?? []) {
      if (characteristic.mode !== 'purchased') continue;
      const versionValue = version.characteristics.find((value) => {
        const rule = rules.find((entry) => entry.code === value.ruleCode);

        return rule?.code === characteristic.characteristic_code;
      });
      if (!versionValue) continue;
      const rung = characteristic.purchase?.find((level) => this.sameDimensional(level.value, versionValue.base));
      if (rung) result.push({ characteristicCode: characteristic.characteristic_code, cost: rung.cost });
    }

    return result;
  }

  private sameDimensional(a: DimensionalNumberValue, b: DimensionalNumberValue): boolean {
    return a.base === b.base && a.size === b.size;
  }

  /** Число параметра для пула `parameter_sum_tables`: база, приведённая к целому (4↓ → 2). */
  private numericOf(parameters: Record<string, number | DimensionalNumberValue> | undefined, code: string): number {
    const raw = parameters?.[code];
    if (raw === undefined) return 0;

    return new DimensionalNumber(typeof raw === 'number' ? { base: raw, size: 0 } : raw).toNumber();
  }

  /** Ограничивает размерное значение интервалом [min, max] параметра, сохраняя пару база/размер. */
  private clampDimensional(
    value: DimensionalNumberValue,
    parameter: AbilityParameter | undefined,
  ): DimensionalNumberValue {
    const dimOf = (raw: number | DimensionalNumberValue): DimensionalNumber =>
      new DimensionalNumber(typeof raw === 'number' ? { base: raw, size: 0 } : raw);
    let result = new DimensionalNumber(value);
    if (parameter?.min !== undefined) {
      const min = dimOf(parameter.min);
      if (result.compare(min) < 0) result = min;
    }
    if (parameter?.max !== undefined) {
      const max = dimOf(parameter.max);
      if (result.compare(max) > 0) result = max;
    }

    return { base: result.value.base, size: result.value.size };
  }

  private purchasesOf(build: CharacterBuild, raceRuleCode: string | null, rules: Rule[]): CharacteristicPurchase[] {
    const rule = raceRuleCode === null ? null : rules.find((entry) => entry.code === raceRuleCode);
    const spec = rule?.type === 'race' ? (rule.spec as RaceSpec | undefined) : undefined;
    const purchasedCodes = new Set(
      (spec?.characteristics ?? []).filter((c) => c.mode === 'purchased').map((c) => c.characteristic_code),
    );

    return build.characteristicPurchases.filter((purchase) => purchasedCodes.has(purchase.characteristicCode));
  }

  private pruneStudy(build: CharacterBuild, rules: Rule[]): CharacterBuild {
    if (!this.hasMagicStudyGrants(rules)) return build;
    const unlocks = this.magicStudyUnlock.unlocksOf(build.abilities, rules);
    const granted = this.magicStudyUnlock.grantedPathCodes(build.abilities, rules);
    const kept = build.abilities.filter((ability) => {
      if (!this.isStudyAbility(rules, ability.ruleCode)) return true;
      const spec = this.abilitySpecOf(rules, ability.ruleCode);
      if (!spec) return true;

      return this.magicStudyUnlock.isJustified(
        spec,
        ability.domainCode ?? null,
        unlocks,
        granted,
        rules,
        undefined,
        ability.ruleCode,
      );
    });
    const withParents = kept.filter((ability) => {
      if (!this.isInstanceImprovement(rules, ability.ruleCode)) return true;
      const parentRuleId = this.parentRuleIdOf(rules, ability.ruleCode);
      if (parentRuleId === null) return false;

      return kept.some(
        (parent) =>
          parent.ruleCode === parentRuleId &&
          parent.domain === ability.domain &&
          (parent.domainCode ?? null) === (ability.domainCode ?? null),
      );
    });
    if (withParents.length === build.abilities.length) return build;

    return { ...build, abilities: withParents };
  }

  private hasMagicStudyGrants(rules: Rule[]): boolean {
    return rules.some((rule) => {
      if (rule.type !== 'ability' || !rule.spec || !('type' in rule.spec)) return false;
      const spec = rule.spec as AbilitySpec;
      if (spec.type === 'group') return false;

      return spec.grants.some((entry) => entry.grants.some((grant) => grant.type === 'magic_study'));
    });
  }

  private isStudyBound(build: CharacterBuild, rules: Rule[], ability: CharacterAbility): boolean {
    if (!this.isStudyAbility(rules, ability.ruleCode)) return false;
    const unlocks = this.magicStudyUnlock.unlocksOf(build.abilities, rules);
    const learned = this.magicStudyUnlock.learnedEntries(build.abilities, rules);

    return this.magicStudyUnlock.isBound(unlocks, learned, ability.ruleCode, ability.domainCode ?? null);
  }

  private studyRequirementsMet(build: CharacterBuild, spec: AbilitySpec): boolean {
    if (spec.type === 'group') return true;
    const required: { ability_code: string; min_level: number }[] = [];
    if (spec.parent_ability_code) {
      required.push({ ability_code: spec.parent_ability_code, min_level: 1 });
    }
    for (const requirement of spec.requirements?.find((entry) => entry.level === 1)?.requirements ?? []) {
      if (requirement.type === 'has_ability') {
        required.push({ ability_code: requirement.ability_code, min_level: requirement.min_level ?? 1 });
      }
    }

    return required.every((entry) =>
      build.abilities.some((ability) => ability.ruleCode === entry.ability_code && ability.level >= entry.min_level),
    );
  }

  private isStudyAbility(rules: Rule[], ruleCode: string): boolean {
    const spec = this.abilitySpecOf(rules, ruleCode);
    if (!spec) return false;

    return this.magicPathStudyCost.usesPathStudyCost(spec, rules);
  }

  private abilitySpecOf(rules: Rule[], ruleCode: string): AbilitySpec | null {
    const rule = rules.find((entry) => entry.code === ruleCode);
    if (rule?.type !== 'ability' || !rule.spec || !('type' in rule.spec)) return null;

    return rule.spec as AbilitySpec;
  }

  /**
   * Кардинальность группы (правило type 'group' + group_code участников):
   * - selectLimit 1: при взятии способности снимает остальные взятые способности той же группы;
   * - selectLimit N>1: при полной группе добавление отклоняется (build остаётся без изменений);
   * - selectLimit -1/0: без ограничений.
   */
  private applyGroupSelectLimit(
    abilities: CharacterBuild['abilities'],
    ruleCode: string,
    level: number,
    rules: Rule[],
    previous: CharacterBuild['abilities'],
  ): CharacterBuild['abilities'] {
    if (level < 1) return abilities;

    const rule = rules.find((entry) => entry.code === ruleCode);
    const memberSpec = rule?.type === 'ability' ? (rule.spec as { group_code?: string | null } | undefined) : undefined;
    const groupCode = memberSpec?.group_code;
    if (!groupCode) return abilities;

    const groupRule = rules.find((entry) => entry.type === 'ability' && entry.code === groupCode);
    const groupSpec =
      groupRule?.type === 'ability' ? (groupRule.spec as { selectLimit?: number } | undefined) : undefined;
    const selectLimit = groupSpec?.selectLimit ?? -1;
    if (selectLimit === -1 || selectLimit === 0) return abilities;

    const groupRuleIds = new Set(
      rules
        .filter((entry) => {
          if (entry.type !== 'ability') return false;
          const candidate = (entry.spec as { group_code?: string | null } | undefined)?.group_code;

          return candidate === groupCode;
        })
        .map((entry) => entry.code),
    );

    if (selectLimit === 1) {
      return abilities.filter((ability) => ability.ruleCode === ruleCode || !groupRuleIds.has(ability.ruleCode));
    }

    // Считаем разные правила группы (у множественных навыков несколько экземпляров — один ruleCode).
    const takenInGroup = new Set(
      abilities
        .filter((ability) => ability.ruleCode !== ruleCode && groupRuleIds.has(ability.ruleCode))
        .map((a) => a.ruleCode),
    ).size;
    if (takenInGroup >= selectLimit) return previous;

    return abilities;
  }

  setEthnicity(build: CharacterBuild, code: string | null, text: string | null, rules: Rule[]): CharacterBuild {
    return { ...build, ...this.sanitizeEthnicity({ ethnicityCode: code, ethnicityText: text }, rules) };
  }

  setNativeLanguage(build: CharacterBuild, code: string | null, text: string | null, rules: Rule[]): CharacterBuild {
    const ethnicity = this.sanitizeEthnicity(build, rules);
    const withNative = {
      ...build,
      ...ethnicity,
      nativeLanguageCode: code,
      nativeLanguageText: text,
    };

    return this.nativeLanguage.syncNativeSpeech(withNative, rules);
  }

  private applyInnateGear(build: CharacterBuild, rules: Rule[]): CharacterBuild {
    const next = this.racialInnateGear.applyRacialInnateGear(build, rules);
    const ethnicity = this.sanitizeEthnicity(build, rules);
    const withGear = {
      ...build,
      ...ethnicity,
      inventory: next.inventory,
      abilities: next.abilities,
    };
    // Врождённые предметы из automatic-ссылок расы получают параметры и payload из
    // гранта (кристалл Яппи 4↓): иначе строка появится только после сохранения.
    const granted = rules.length > 0 ? this.grantedItems.apply(withGear, rules) : withGear;

    return this.nativeLanguage.syncNativeSpeech(
      { ...withGear, inventory: granted.inventory, abilities: granted.abilities },
      rules,
    );
  }

  private sanitizeEthnicity(
    build: Pick<CharacterBuild, 'ethnicityCode' | 'ethnicityText'>,
    rules: Rule[],
  ): Pick<CharacterBuild, 'ethnicityCode' | 'ethnicityText'> {
    const code = build.ethnicityCode?.trim() || null;
    if (code) {
      const rule = rules.find((entry) => entry.type === 'ethnicity' && entry.code === code);
      if (rule && this.ethnicities.isPickable(rule)) {
        return { ethnicityCode: code, ethnicityText: null };
      }

      return { ethnicityCode: null, ethnicityText: rule?.name ?? code };
    }

    return { ethnicityCode: null, ethnicityText: build.ethnicityText?.trim() || null };
  }
}
