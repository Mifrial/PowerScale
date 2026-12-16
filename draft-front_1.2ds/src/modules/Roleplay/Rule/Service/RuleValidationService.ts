import { RULE_TYPE_LABELS } from '@/modules/Roleplay/Rule/Constant/RULE_TYPE_LABELS';
import { SCENE_VFX_EFFECTS } from '@/modules/Roleplay/Rule/Constant/Ability/SCENE_VFX_EFFECTS';
import type { SceneVfxSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SceneVfxSpec';
import type { AbilitySpecService } from '@/modules/Roleplay/Rule/Service/Spec/AbilitySpecService';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { AbilityType } from '@/modules/Roleplay/Rule/Enum/Ability/AbilityType';
import type { ActionComponent } from '@/modules/Roleplay/Rule/Dto/Ability/ActionComponent';
import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';
import type { ScalarCondition } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { Requirement } from '@/modules/Roleplay/Rule/Dto/Ability/Requirement';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { ItemModifierSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemModifierSpec';
import type { CheckSpec } from '@/modules/Roleplay/Rule/Dto/Check/CheckSpec';
import type { MagicPathSpec } from '@/modules/Roleplay/Rule/Dto/MagicPath/MagicPathSpec';
import { checkResolutionService } from '@/modules/Roleplay/Rule/Service/Instance/checkResolutionService';
import { damageTypeSpecService } from '@/modules/Roleplay/Rule/Service/Instance/damageTypeSpecService';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import type { BodyBaseSpec, BodyItemOverride, BodyPlanSpec } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import type { CharacteristicSpec } from '@/modules/Roleplay/Rule/Dto/CharacteristicSpec';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import { MAIM_THRESHOLD_KEYS } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import type { AgeSpec } from '@/modules/Roleplay/Rule/Dto/Age/AgeSpec';
import type { SenseSpec } from '@/modules/Roleplay/Rule/Dto/SenseSpec';
import type { LanguageSpec } from '@/modules/Roleplay/Rule/Dto/LanguageSpec';
import { languageSpecService } from '@/modules/Roleplay/Rule/Service/Instance/languageSpecService';
import { languageRelatednessService } from '@/modules/Roleplay/Rule/Service/Instance/languageRelatednessService';
import { ethnicitySpecService } from '@/modules/Roleplay/Rule/Service/Instance/ethnicitySpecService';
import { ethnicityTreeService } from '@/modules/Roleplay/Rule/Service/Instance/ethnicityTreeService';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';
import type { Keyword } from '@/modules/Roleplay/Keyword/Dto/Keyword';
import type { CatalogValidationResult } from '@/modules/Roleplay/Rule/Dto/CatalogValidationResult';
import type { ReferenceTargetType } from '@/modules/Roleplay/Rule/Dto/ReferenceTargetType';
import type { ReferenceError } from '@/modules/Roleplay/Rule/Dto/ReferenceError';
import type { AbilityStructureError } from '@/modules/Roleplay/Rule/Dto/AbilityStructureError';
import type { RaceStructureError } from '@/modules/Roleplay/Rule/Dto/RaceStructureError';
import type { RefExpectation } from '@/modules/Roleplay/Rule/Dto/RefExpectation';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ActionOperation } from '@/modules/Roleplay/Rule/Dto/Ability/ActionOperation';
import type { MovementDistanceExpression } from '@/modules/Roleplay/Rule/Dto/Ability/MovementDistanceExpression';
import type { SpellDuration } from '@/modules/Roleplay/Rule/Dto/Ability/SpellDuration';
import type { SpellDamage } from '@/modules/Roleplay/Rule/Dto/Ability/SpellDamage';
import type { SpellValue } from '@/modules/Roleplay/Rule/Dto/Ability/SpellValue';
import type { HitResolution } from '@/modules/Roleplay/Rule/Dto/Ability/HitResolution';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { FormulaValidationService } from '@/modules/Roleplay/Rule/Service/FormulaValidationService';
import { spellUpgradeNormalizer } from '@/modules/Roleplay/Rule/Service/Spec/SpellUpgradeNormalizer';

export class RuleValidationService {
  constructor(
    private readonly abilitySpec: AbilitySpecService,
    private readonly formulaValidation = new FormulaValidationService(),
  ) {}

  expectedTypeLabel(type: ReferenceTargetType): string {
    if (type === 'keyword') return 'Признак';

    return RULE_TYPE_LABELS[type];
  }

  /**
   * Тот же набор проверок, что публикация: ссылки, код, структура спек, цикл видов.
   */
  validateCatalog(effective: Rule[], keywords: Keyword[]): CatalogValidationResult {
    const items = [
      ...this.validateRuleReferences(
        effective,
        keywords.map((keyword) => ({ code: keyword.code, name: keyword.name })),
      ).map((error) => ({
        ruleCode: error.ruleCode,
        ruleName: error.ruleName,
        message: this.formatReferenceError(error),
      })),
      ...this.validateRuleCodeFormat(effective),
      ...this.validateAbilityStructure(effective, keywords),
      ...this.validateRaceStructure(effective),
      ...this.validateSpeciesStructure(effective),
      ...this.validateBodyPlanStructure(effective),
      ...this.validateItemModifierStructure(effective),
      ...this.validateItemSpellEffects(effective),
      ...this.validateWeaponDodgeBenefit(effective),
      ...this.validateCheckStructure(effective),
      ...this.validateStateStructure(effective),
      ...this.validateDamageTypeStructure(effective),
      ...this.validateDamageScopeGroups(effective),
      ...this.validateScopedCharacteristicModify(effective),
      ...this.validateAgeStructure(effective),
      ...this.validateSenseStructure(effective),
      ...this.validateLanguageStructure(effective),
      ...this.validateEthnicityStructure(effective),
      ...this.formulaValidation.validate(effective),
    ];
    const spaceErrors: string[] = [];
    const speciesCycle = this.findSpeciesCycle(effective);
    if (speciesCycle) spaceErrors.push(this.formatSpeciesCycle(speciesCycle));
    const languageCycle = languageRelatednessService.findCycle(effective);
    if (languageCycle) spaceErrors.push(this.formatLanguageCycle(languageCycle));
    const ethnicityCycle = ethnicityTreeService.findCycle(effective);
    if (ethnicityCycle) spaceErrors.push(this.formatEthnicityCycle(ethnicityCycle));

    return {
      items,
      spaceErrors,
    };
  }

  blockingMessagesForRule(result: CatalogValidationResult, ruleCode: string): string[] {
    return [
      ...result.items.filter((item) => item.ruleCode === ruleCode).map((item) => item.message),
      ...result.spaceErrors,
    ];
  }

  /**
   * Проверяет, что все строковые ссылки (*_code) в правилах указывают на существующие
   * правила нужного типа. Возвращает массив ошибок (пустой = валидно).
   */
  validateRuleReferences(rules: Rule[], keywords: { code: string; name: string }[]): ReferenceError[] {
    const byCode = new Map<string, Rule>();
    for (const rule of rules) byCode.set(rule.code, rule);
    const keywordCodes = new Set(keywords.map((t) => t.code));

    const errors: ReferenceError[] = [];
    const refs: { rule: Rule; ref: RefExpectation }[] = [];

    for (const rule of rules) {
      this.collectSpecRefs(rule, (ref) => {
        refs.push({ rule, ref });
      });
    }

    for (const { rule, ref } of refs) {
      if (ref.type === 'keyword') {
        if (!keywordCodes.has(ref.code)) {
          errors.push({ ruleName: rule.name, ruleCode: rule.code, refCode: ref.code, expectedType: ref.type });
        }
        continue;
      }
      const target = byCode.get(ref.code);
      if (!target) {
        errors.push({ ruleName: rule.name, ruleCode: rule.code, refCode: ref.code, expectedType: ref.type });
        continue;
      }
      if (target.type !== ref.type) {
        errors.push({ ruleName: rule.name, ruleCode: rule.code, refCode: ref.code, expectedType: ref.type });
      }
    }

    return errors;
  }

  formatReferenceError(err: ReferenceError): string {
    return `${err.ruleName} → ссылка на "${err.refCode}" (нужен тип «${this.expectedTypeLabel(err.expectedType)}»)`;
  }

  /**
   * Проверяет формат кода правила: латиница, `-`, `_`, цифры 0-9 (ТР §3 — глобальный
   * семантический ключ; кириллица и пробелы недопустимы).
   */
  validateRuleCodeFormat(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    for (const rule of rules) {
      if (!/^[a-z0-9_-]+$/.test(rule.code)) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'код должен состоять из латиницы, цифр 0-9, символов «-» и «_»',
        });
      }
    }

    return errors;
  }

  /**
   * Структурная валидация способностей по типу: обязательная ОД-стоимость,
   * шаги/переходы процесса, контракт заклинания и компоненты действия.
   */
  validateAbilityStructure(
    rules: Rule[],
    keywords: { id: number; code: string; name: string }[],
  ): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    const turnResource = rules.find((item) => {
      if (item.type !== 'resource') return false;
      const spec = item.spec as ResourceSpec | undefined;

      return spec?.auto_add === true;
    });
    const turnResourceCode = turnResource?.code ?? '';

    for (const rule of rules) {
      if (rule.type !== 'ability') continue;
      const spec = rule.spec as AbilitySpec | undefined;
      if (!spec) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'способность должна содержать спеку',
        });
        continue;
      }
      const type = this.abilityTypeFromRule(rule, keywords);
      if (!type) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'у способности должен быть выбран тип',
        });
        continue;
      }

      errors.push(...this.validateParameterBounds(rule, spec));
      errors.push(...this.validateGrantedBudget(rule, spec, rules));
      errors.push(...this.validateInjuryThresholds(rule, spec));
      errors.push(...this.validateLineageGrants(rule, spec));
      errors.push(...this.validatePurchaseDiscountGrants(rule, spec, rules));
      for (const key of this.abilitySpec.unsupportedKeys(spec, type)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `поле «${key}» не относится к типу способности — очистите его до проверки`,
        });
      }
      const components = 'action_components' in spec ? spec.action_components : [];
      const operations = 'operations' in spec ? (spec.operations ?? []) : [];
      errors.push(...this.validateActionOperations(rule, operations));
      const attackMode = 'attack_mode' in spec ? spec.attack_mode : undefined;
      if (attackMode !== undefined && attackMode !== 'single' && attackMode !== 'wide') {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'режим атаки должен быть «single» или «wide»',
        });
      }
      const maxTargets = 'max_targets' in spec ? spec.max_targets : undefined;
      if (maxTargets !== undefined && (!Number.isInteger(maxTargets) || maxTargets < 1)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'максимальное количество целей должно быть положительным целым числом',
        });
      }
      if (maxTargets !== undefined && attackMode !== 'wide') {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'максимальное количество целей можно указывать только для широкой атаки',
        });
      }
      const wideTargetAdvantage = 'wide_target_check_advantage' in spec ? spec.wide_target_check_advantage : undefined;
      if (wideTargetAdvantage !== undefined && !Number.isInteger(wideTargetAdvantage)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'помеха за лишнюю цель должна быть целым числом',
        });
      }
      if (wideTargetAdvantage !== undefined && (maxTargets ?? 1) < 2) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'помеху за лишнюю цель можно указывать только при максимуме целей больше 1',
        });
      }
      const actionEffects = 'action_effects' in spec ? (spec.action_effects ?? []) : [];
      if (
        actionEffects.length > 0 &&
        !(['action', 'spell', 'skill', 'trait', 'feature'] as AbilityType[]).includes(type)
      ) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'временные эффекты действия доступны действию, заклинанию, навыку, черте и особенности',
        });
      }
      errors.push(...this.validateConcomitant(rule, spec, type, components, actionEffects, turnResourceCode));
      errors.push(...this.validateVfx(rule, spec));
      errors.push(...this.validateRequirementShape(rule, 'requirements' in spec ? (spec.requirements ?? []) : []));
      const push = 'push' in spec ? spec.push : undefined;
      if (push) {
        if (type !== 'action') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'спека толчка доступна только действию',
          });
        }
        if (push.check !== undefined && push.check.trim() === '') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'код проверки толчка не может быть пустым',
          });
        }
        if (push.damage_modifier !== undefined && !Number.isInteger(push.damage_modifier)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'сдвиг урона толчка должен быть целым числом',
          });
        }
        if (
          push.stability_bonus_cap !== undefined &&
          (!Number.isInteger(push.stability_bonus_cap) || push.stability_bonus_cap < 1)
        ) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'потолок бонуса Устойчивости толчка должен быть целым числом ≥ 1',
          });
        }
        if (push.profiles !== 'hands_or_shield' && push.profiles !== 'slashing_or_blunt_strike') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'профили толчка должны быть «hands_or_shield» или «slashing_or_blunt_strike»',
          });
        }
        if (
          push.block_profiles !== undefined &&
          !['any', 'hands_or_shield', 'shield_only', 'none', 'slashing_or_blunt_strike'].includes(push.block_profiles)
        ) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message:
              'профили блока толчка должны быть any, hands_or_shield, shield_only, none или slashing_or_blunt_strike',
          });
        }
        for (const divisor of Object.values(push.posture_rating_divisor_by_damage_type ?? {})) {
          if (!Number.isInteger(divisor) || divisor < 2) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'делитель РУ позы толчка должен быть целым числом ≥ 2',
            });
          }
        }
      }
      for (const effect of actionEffects) {
        if ('scope' in effect) {
          if (effect.scope.components.length === 0) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'эффект действия должен указывать хотя бы один тип элемента атаки',
            });
          }
          if (effect.scope.hit_count !== 'all' && effect.scope.hit_count < 1) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'количество элементов атаки в эффекте должно быть положительным или «all»',
            });
          }
        }
        if (
          effect.type === 'current_action_attack_characteristic_from_success_rating' &&
          (!Number.isFinite(effect.floor_div) || effect.floor_div < 1 || !Number.isFinite(effect.cap) || effect.cap < 1)
        ) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'бонус силы от РУ должен иметь floor_div ≥ 1 и cap ≥ 1',
          });
        }
        if (
          effect.type === 'current_action_attack_characteristic_modifier' &&
          (!Number.isFinite(effect.delta) || effect.delta === 0)
        ) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'модификатор силы действия должен иметь ненулевое числовое значение',
          });
        }
        if (effect.type === 'apply_state') {
          if (!effect.state_code) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'эффект apply_state должен указывать состояние',
            });
          } else if (!rules.some((entry) => entry.code === effect.state_code && entry.type === 'state')) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `эффект ссылается на отсутствующее состояние «${effect.state_code}»`,
            });
          }
          errors.push(...this.validateEffectMap(rule, effect.parameter_map, 'параметры состояния'));
          errors.push(...this.validateEffectMap(rule, effect.choices, 'выбор кодов'));
        }
        if (effect.type === 'action_modifier') {
          if (effect.scope.components.length === 0) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'модификатор действия должен указывать компонент атаки',
            });
          }
          if (
            effect.check &&
            (!effect.check.code || !Number.isInteger(effect.check.difficulty) || effect.check.difficulty < 1)
          ) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'проверка модификатора действия должна указывать код и сложность ≥ 1',
            });
          }
          if (effect.effects.length === 0) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'модификатор действия должен указывать последствия',
            });
          }
          for (const outcome of effect.effects) {
            if (outcome.type === 'self_damage' && !outcome.damage_type_code) {
              errors.push({
                ruleName: rule.name,
                ruleCode: rule.code,
                message: 'урон себе в модификаторе действия должен указывать тип урона',
              });
            }
            if (
              outcome.type === 'self_damage' &&
              outcome.mode !== undefined &&
              outcome.mode !== 'strongest' &&
              outcome.mode !== 'each'
            ) {
              errors.push({
                ruleName: rule.name,
                ruleCode: rule.code,
                message: 'режим урона себе должен быть strongest или each',
              });
            }
          }
        }
        if (
          effect.type === 'after_action_until_resource_spent_check_modifier' &&
          (effect.amount <= 0 || effect.check_codes.length === 0)
        ) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'длительный эффект должен иметь положительный лимит траты и проверки',
          });
        }
      }

      if (type === 'action' || type === 'spell') {
        const costs = components.filter(
          (c): c is Extract<ActionComponent, { type: 'resource' }> => c.type === 'resource',
        );
        if (turnResourceCode && !this.hasActionPointCost(costs, turnResourceCode)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'действие требует минимум 1 ОД (стоимость в «Очки Действий» ≥ 1)',
          });
        }
      }

      if (type === 'process') {
        const steps = 'process' in spec ? (spec.process?.steps ?? []) : [];
        if (steps.length === 0) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'процесс должен содержать хотя бы один шаг',
          });
        }
        const stepCodes = new Set(steps.filter((s) => s.code).map((s) => s.code));
        for (const step of steps) {
          errors.push(...this.validateActionOperations(rule, step.operations ?? []));
          if (!step.interruption) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `шаг «${step.name || step.code}» должен иметь обычное или экстренное прерывание`,
            });
          }
          if (turnResourceCode && !this.hasActionPointCost(step.costs ?? [], turnResourceCode)) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `шаг «${step.name || step.code}» требует минимум 1 ОД`,
            });
          }
        }
        const startStep = 'process' in spec ? spec.process?.start_step_code : undefined;
        if (startStep && !stepCodes.has(startStep)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `начальный шаг «${startStep}» не существует`,
          });
        }
        for (const exitStep of 'process' in spec ? (spec.process?.exit_step_codes ?? []) : []) {
          if (!stepCodes.has(exitStep)) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `выход из процесса: шаг «${exitStep}» не существует`,
            });
          }
        }
        const transition = 'process' in spec ? spec.process?.transition : undefined;
        if (transition?.mode === 'custom') {
          for (const edge of transition.edges ?? []) {
            if (edge.from && !stepCodes.has(edge.from)) {
              errors.push({
                ruleName: rule.name,
                ruleCode: rule.code,
                message: `переход: шаг «${edge.from}» не существует`,
              });
            }
            if (edge.to && !stepCodes.has(edge.to)) {
              errors.push({
                ruleName: rule.name,
                ruleCode: rule.code,
                message: `переход: шаг «${edge.to}» не существует`,
              });
            }
          }
        }
      }

      if (type === 'spell') {
        errors.push(...this.validateSpellContract(rule, spec));
      }
      if (spec.type !== 'group') {
        errors.push(...this.validateSpellUpgrade(rule, spec, rules));
        errors.push(...this.validateStrikeUpgrade(rule, spec));
        errors.push(...this.validateStrikeManeuver(rule, spec));
        errors.push(...this.validateManeuverBoost(rule, spec));
      }

      for (const component of components) {
        if (component.type === 'somatic' && component.occupy_hands !== undefined) {
          if (!Number.isInteger(component.occupy_hands) || component.occupy_hands < 1 || component.occupy_hands > 2) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: 'соматический компонент занимает 1 или 2 руки',
            });
          }
        }
        if (component.type !== 'material') continue;
        const hasItem = !!component.item_code;
        const hasTags = !!component.keyword_codes?.length;
        if (hasItem === hasTags) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'материальный компонент должен указывать предмет или набор признаков',
          });
        }
        if (hasItem && component.item_code) {
          const exists = rules.some((r) => r.code === component.item_code && r.type === 'item');
          if (!exists) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `материальный компонент ссылается на отсутствующий предмет «${component.item_code}»`,
            });
          }
        }
      }
    }

    return errors;
  }

  /**
   * Структура состояния: тики, параметры и `state_modify` в новой форме.
   * Старые флаги и `damage_over_time` в `effects` новая публикация не принимает.
   */
  validateStateStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const serverChecks = new Set<string>();
    const legacy = [
      'blood_loss',
      'decline_weakness',
      'decline_disabled',
      'decline_unconscious',
      'burning',
      'poisoning',
      'magic_deviation',
    ];
    for (const rule of rules) {
      if (rule.type !== 'state') continue;
      const spec = rule.spec as StateSpec | undefined;
      if (!spec) continue;
      const fail = (message: string) => errors.push({ ruleCode: rule.code, ruleName: rule.name, message });

      for (const flag of legacy) {
        if ((spec as unknown as Record<string, unknown>)[flag] !== undefined) {
          fail(`устаревшее поле «${flag}»: поведение задаётся тиками и параметрами`);
        }
      }
      if (spec.value_type !== 'number' && (spec.value_min != null || spec.value_max != null)) {
        fail('диапазон значения допустим только для number');
      }
      if (spec.aggregation === 'set' && spec.value_type !== 'number') {
        fail('агрегация set только для number');
      }
      if (typeof spec.value_min === 'number' && typeof spec.value_max === 'number' && spec.value_min > spec.value_max) {
        fail('минимум значения больше максимума');
      }

      if (spec.death_check_code) {
        if (spec.maim !== true) {
          fail('death_check_code допустим только у состояния с maim');
        }
        const deathStates = rules.filter(
          (candidate) => candidate.type === 'state' && (candidate.spec as StateSpec | undefined)?.death === true,
        );
        if (deathStates.length !== 1) {
          fail('с death_check_code в составе должно быть ровно одно состояние смерти');
        }
      }
      const lethalFailure = spec.maim_thresholds?.lethal_failure;
      if (lethalFailure !== undefined && (!Number.isInteger(lethalFailure) || lethalFailure < 1)) {
        fail('maim_thresholds.lethal_failure должен быть целым ≥ 1');
      }
      if (spec.death === true) {
        if (spec.suppressed_state_codes?.includes(rule.code)) {
          fail('состояние смерти не может подавлять себя');
        }
        const suppressedByOther = rules.some(
          (candidate) =>
            candidate.code !== rule.code &&
            candidate.type === 'state' &&
            (candidate.spec as StateSpec | undefined)?.suppressed_state_codes?.includes(rule.code) === true,
        );
        if (suppressedByOther) {
          fail('состояние смерти не может подавляться');
        }
      }

      const parameterCodes = new Set<string>();
      let codeParameterCount = 0;
      for (const parameter of spec.parameters ?? []) {
        if (!parameter.code) fail('параметр без кода');
        if (parameter.code === 'value') fail('код «value» зарезервирован под значение строки');
        if (parameterCodes.has(parameter.code)) fail(`параметр «${parameter.code}» объявлен дважды`);
        parameterCodes.add(parameter.code);
        if (parameter.code === 'duration' && parameter.type !== 'duration') {
          fail('код «duration» обязан иметь тип duration');
        }
        if (parameter.required === true && parameter.default !== undefined) {
          fail(`параметр «${parameter.code}»: обязательный не задаёт default`);
        }
        if (typeof parameter.min === 'number' && typeof parameter.max === 'number' && parameter.min > parameter.max) {
          fail(`параметр «${parameter.code}»: минимум больше максимума`);
        }
        if (parameter.type === 'code') {
          codeParameterCount += 1;
          if (
            parameter.max_choices !== undefined &&
            (!Number.isInteger(parameter.max_choices) || parameter.max_choices < 1)
          ) {
            fail(`параметр «${parameter.code}»: max_choices должен быть целым ≥ 1`);
          }
          if (parameter.default !== undefined) {
            if (
              !Array.isArray(parameter.default) ||
              parameter.default.some((value) => typeof value !== 'string' || value.trim() === '')
            ) {
              fail(`параметр «${parameter.code}»: default должен быть массивом непустых строк`);
            } else if (new Set(parameter.default).size !== parameter.default.length) {
              fail(`параметр «${parameter.code}»: default содержит повторы`);
            } else if (parameter.max_choices !== undefined && parameter.default.length > parameter.max_choices) {
              fail(`параметр «${parameter.code}»: default длиннее max_choices`);
            }
          }
        } else if (parameter.max_choices !== undefined) {
          fail(`параметр «${parameter.code}»: max_choices только для типа code`);
        }
      }
      if (codeParameterCount > 1) fail('у состояния допустим только один параметр типа code');

      const catalog = spec.effects_by_code;
      const hasCatalog = catalog !== null && typeof catalog === 'object' && Object.keys(catalog).length > 0;
      if (catalog !== undefined && catalog !== null && !Array.isArray(catalog)) {
        for (const [code, list] of Object.entries(catalog)) {
          if (!code.trim()) fail('эффект каталога без кода');
          if (!Array.isArray(list) || list.length === 0) {
            fail(`каталог «${code}»: нужен непустой список эффектов`);
          }
        }
      }
      if (catalog !== undefined && (catalog === null || typeof catalog !== 'object' || Array.isArray(catalog))) {
        fail('effects_by_code должен быть объектом код → список эффектов');
      }

      const tickCatalog = spec.ticks_by_code;
      const hasTickCatalog =
        tickCatalog !== null && typeof tickCatalog === 'object' && Object.keys(tickCatalog).length > 0;
      if (tickCatalog !== undefined && tickCatalog !== null && !Array.isArray(tickCatalog)) {
        for (const [code, list] of Object.entries(tickCatalog)) {
          if (!code.trim()) fail('тик каталога без кода');
          if (!Array.isArray(list) || list.length === 0) {
            fail(`тики каталога «${code}»: нужен непустой список`);
          } else if (list.some((tick) => tick.type !== 'state_remove')) {
            fail(`тики каталога «${code}»: поддерживается только state_remove`);
          }
        }
      }
      if (
        tickCatalog !== undefined &&
        (tickCatalog === null || typeof tickCatalog !== 'object' || Array.isArray(tickCatalog))
      ) {
        fail('ticks_by_code должен быть объектом код → список тиков');
      }
      if (codeParameterCount > 0 && !hasCatalog && !hasTickCatalog) {
        fail('параметр типа code требует непустой effects_by_code или ticks_by_code');
      }
      if (codeParameterCount === 0 && (hasCatalog || hasTickCatalog)) {
        fail('effects_by_code/ticks_by_code требует параметр типа code');
      }

      const checkEffects = (list: StateEffect[], prefix: string): void => {
        const failEffect = (message: string) => fail(prefix ? `${prefix}: ${message}` : message);
        if (list.some((effect) => effect.type === 'damage_over_time')) {
          failEffect('damage_over_time задаётся только в тиках');
        }
        const setTargets = new Set<string>();
        for (const effect of list) {
          if (effect.type === 'resistance') {
            if (!effect.damage_type_code?.trim()) failEffect('resistance без типа урона');
            if (!effect.source_code?.trim()) failEffect('resistance без источника');
          }
          if (effect.type === 'defense') {
            if (!effect.source_code?.trim()) failEffect('defense без источника');
            if (
              effect.durability !== undefined &&
              effect.durability !== null &&
              (!Number.isInteger(effect.durability) || effect.durability < 0)
            ) {
              failEffect('defense: durability должен быть null или целым ≥ 0');
            }
          }
          if (effect.type === 'defense_slot') {
            if (!effect.target_item_code?.trim()) failEffect('defense_slot без предмета');
            if (!effect.source_code?.trim()) failEffect('defense_slot без источника');
            if (
              effect.durability !== undefined &&
              effect.durability !== null &&
              (!Number.isInteger(effect.durability) || effect.durability < 0)
            ) {
              failEffect('defense_slot: durability должен быть null или целым ≥ 0');
            }
          }
          if (effect.type !== 'state_modify') continue;
          const key = `${effect.target_state_code}:${effect.target}`;
          if (!effect.target_state_code) failEffect('state_modify без целевого состояния');
          if (effect.target === 'decay') {
            if (effect.operation !== 'set') failEffect('цель decay принимает только операцию set');
            if (!effect.decay) failEffect('цель decay с set требует новое затухание');
          } else if (!effect.value) {
            failEffect(`state_modify цели ${effect.target} требует формулу value`);
          }
          if (effect.operation === 'set') {
            if (setTargets.has(key)) failEffect(`второй set на «${key}»`);
            setTargets.add(key);
          }
        }
      };
      checkEffects(spec.effects ?? [], '');
      for (const [code, list] of Object.entries(catalog ?? {})) {
        if (!Array.isArray(list)) continue;
        checkEffects(list, `каталог «${code}»`);
      }

      let dots = 0;
      const checkTick = (tick: StateTickEffect, prefix: string): void => {
        const failTick = (message: string) => fail(prefix ? `${prefix}: ${message}` : message);
        if (tick.type === 'damage_over_time') dots += 1;
        if (tick.type === 'state_add' && !tick.target_state_code) failTick('state_add без целевого состояния');
        if (tick.type === 'state_remove') {
          if (!tick.target_state_code) failTick('state_remove без целевого состояния');
          if (!(tick.amount as { type?: string } | undefined)) failTick('state_remove без формулы снятия');
        }
        if (tick.type === 'state_raise') {
          if (!tick.target_state_code) failTick('state_raise без целевого состояния');
          if (!(tick.every > 0)) failTick('state_raise: шаг должен быть положительным');
        }
        if (tick.type === 'state_value_step' && !(tick.amount as { type?: string } | undefined)) {
          failTick('state_value_step без формулы шага');
        }
        if (tick.type === 'parameter_check') {
          if (!tick.parameter) failTick('parameter_check без параметра');
          else if (!parameterCodes.has(tick.parameter)) {
            failTick(`parameter_check: параметр «${tick.parameter}» не объявлен`);
          }
          if (!tick.check_code) failTick('parameter_check без проверки');
        }
        if (tick.type === 'state_check') {
          if (!tick.target_state_code) failTick('state_check без целевого состояния');
          if (!tick.check_code) failTick('state_check без проверки');
          if (!(tick.step > 0)) failTick('state_check: шаг должен быть положительным');
        }
      };
      for (const tick of spec.ticks ?? []) checkTick(tick, '');
      for (const [code, list] of Object.entries(tickCatalog ?? {})) {
        if (!Array.isArray(list)) continue;
        for (const tick of list) checkTick(tick as StateTickEffect, `тики каталога «${code}»`);
      }
      if (dots > 1) fail('у состояния допустим только один damage_over_time');

      if (spec.increase_check_code) serverChecks.add(spec.increase_check_code);
      if (spec.maim === true && spec.check_code) serverChecks.add(spec.check_code);
      if (spec.maim === true && spec.death_check_code) serverChecks.add(spec.death_check_code);
      for (const tick of spec.ticks ?? []) {
        if (tick.type === 'parameter_check' || tick.type === 'state_check') serverChecks.add(tick.check_code);
      }
      for (const list of Object.values(tickCatalog ?? {})) {
        if (!Array.isArray(list)) continue;
        for (const tick of list) {
          if (tick.type === 'parameter_check' || tick.type === 'state_check') serverChecks.add(tick.check_code);
        }
      }
    }

    for (const code of serverChecks) {
      const check = byCode.get(code);
      const checkSpec = check ? checkResolutionService.asCheckSpec(check) : null;
      if (!checkSpec) {
        errors.push({ ruleCode: code, ruleName: check?.name ?? code, message: 'серверная проверка не найдена' });
        continue;
      }
      const characteristic = checkResolutionService.resolveCheckCharacteristicCode(code, rules, null);
      if (!characteristic && !checkSpec.roll_pool) {
        errors.push({
          ruleCode: code,
          ruleName: check?.name ?? code,
          message: 'серверная проверка без характеристики обязана задать roll_pool',
        });
      }
    }

    return errors;
  }

  /** Цикл наследования и обязательные поля проверки. */
  validateCheckStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const byCode = new Map(rules.filter((rule) => rule.type === 'check').map((rule) => [rule.code, rule]));

    for (const rule of rules) {
      if (rule.type !== 'check') continue;
      const spec = checkResolutionService.asCheckSpec(rule);
      if (!spec) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'проверка должна содержать спеку type check',
        });
        continue;
      }
      if (spec.difficulty_input.kind === 'from_state' && !spec.difficulty_input.state_code?.trim()) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'сложность из состояния требует state_code',
        });
      }
      if (spec.roll_pool) {
        if (!(spec.roll_pool.dice_count > 0)) {
          errors.push({ ruleCode: rule.code, ruleName: rule.name, message: 'пул проверки: число кубов больше нуля' });
        }
        if (spec.roll_pool.die_faces != null && !(spec.roll_pool.die_faces >= 2)) {
          errors.push({ ruleCode: rule.code, ruleName: rule.name, message: 'пул проверки: граней не меньше двух' });
        }
        const chain = checkResolutionService.resolveCheckCharacteristicCode(rule.code, rules, null);
        if (chain) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: 'свой пул допустим только без характеристики',
          });
        }
      }
      const roleByCode = new Map<string, string>();
      for (const outcome of spec.outcomes ?? []) {
        if (!outcome.role) continue;
        if (!outcome.state_rule_code) {
          errors.push({ ruleCode: rule.code, ruleName: rule.name, message: 'роль исхода без состояния' });
          continue;
        }
        const previous = roleByCode.get(outcome.state_rule_code);
        if (previous && previous !== outcome.role) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: `состояние «${outcome.state_rule_code}» имеет разные роли упадка`,
          });
          continue;
        }
        roleByCode.set(outcome.state_rule_code, outcome.role);
      }
      if (spec.attached_rule_codes) {
        const byAnyCode = new Map(rules.map((entry) => [entry.code, entry]));
        for (const code of spec.attached_rule_codes) {
          const attached = byAnyCode.get(code);
          if (!attached) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `правило броска «${code}» не найдено`,
            });
            continue;
          }
          if (attached.type === 'check' || attached.mechanics.length === 0) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `«${code}» нельзя повесить на бросок проверки`,
            });
          }
        }
      }
      if (spec.failure_rule_codes) {
        const byAnyCode = new Map(rules.map((entry) => [entry.code, entry]));
        for (const code of spec.failure_rule_codes) {
          if (!byAnyCode.has(code)) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `правило последствий провала «${code}» не найдено`,
            });
          }
        }
      }
      const seen = new Set<string>([rule.code]);
      let parentCode = spec.parent_check_code ?? '';
      while (parentCode) {
        if (seen.has(parentCode)) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: 'цикл в наследовании проверки',
          });
          break;
        }
        seen.add(parentCode);
        const parent = byCode.get(parentCode);
        parentCode = checkResolutionService.asCheckSpec(parent)?.parent_check_code ?? '';
      }
    }

    return errors;
  }

  /** Склонения и потолок РУ типа урона. */
  validateDamageTypeStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];

    for (const rule of rules) {
      if (rule.type !== 'damage_type') continue;
      const spec = damageTypeSpecService.asDamageTypeSpec(rule);
      if (!spec) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'тип урона должен содержать спеку type damage_type',
        });
        continue;
      }
      if (!spec.forms.genitive.trim() || !spec.forms.dative.trim()) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'у типа урона должны быть заполнены родительный и дательный',
        });
      }
      const cap = spec.max_success_rating;
      if (cap != null && (!Number.isInteger(cap) || cap < 1)) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'потолок множителя РУ должен быть целым ≥ 1',
        });
      }
    }

    return errors;
  }

  /** Группы типов урона должны быть объявлены хотя бы одной карточкой. */
  validateDamageScopeGroups(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const known = new Set<string>();
    for (const rule of rules) {
      if (rule.type !== 'damage_type') continue;
      for (const group of damageTypeSpecService.asDamageTypeSpec(rule)?.groups ?? []) {
        known.add(group);
      }
    }

    const check = (rule: Rule, groups: string[] | undefined, owner: string): void => {
      for (const group of groups ?? []) {
        if (known.has(group)) continue;
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: `${owner}: группа урона «${group}» не объявлена`,
        });
      }
    };

    for (const rule of rules) {
      if (rule.type === 'ability') {
        const ability = rule.spec as AbilitySpec | undefined;
        const entries = ability && 'grants' in ability ? (ability.grants ?? []) : [];
        for (const entry of entries) {
          for (const grant of entry.grants ?? []) {
            if (grant.type === 'characteristic_modify') check(rule, grant.damage_type_groups, 'грант');
          }
        }
      }
      if (rule.type === 'state') {
        const state = rule.spec as StateSpec | undefined;
        for (const effect of state ? this.stateEffects(state) : []) {
          if (effect.type === 'characteristic_modify') check(rule, effect.damage_type_groups, 'эффект');
        }
      }
    }

    return errors;
  }

  /** `check_codes` и damage-скоуп на одном characteristic_modify несовместимы. */
  validateScopedCharacteristicModify(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const check = (
      rule: Rule,
      owner: string,
      checkCodes: string[] | undefined,
      checkKeywords: string[] | undefined,
      damageCodes: string[] | undefined,
      groups: string[] | undefined,
    ): void => {
      if ((damageCodes?.length ?? 0) === 0 && (groups?.length ?? 0) === 0) return;
      if ((checkCodes?.length ?? 0) > 0) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: `${owner}.characteristic_modify: check_codes и damage-скоуп несовместимы`,
        });
      }
      if ((checkKeywords?.length ?? 0) > 0) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: `${owner}.characteristic_modify: check_keywords и damage-скоуп несовместимы`,
        });
      }
    };

    for (const rule of rules) {
      if (rule.type === 'ability') {
        const ability = rule.spec as AbilitySpec | undefined;
        const entries = ability && 'grants' in ability ? (ability.grants ?? []) : [];
        for (const entry of entries) {
          for (const grant of entry.grants ?? []) {
            if (grant.type === 'characteristic_modify') {
              check(rule, 'грант', grant.check_codes, undefined, grant.damage_type_codes, grant.damage_type_groups);
            }
          }
        }
      }
      if (rule.type === 'state') {
        const state = rule.spec as StateSpec | undefined;
        for (const effect of state ? this.stateEffects(state) : []) {
          if (effect.type === 'characteristic_modify') {
            check(
              rule,
              'эффект',
              effect.check_codes,
              effect.check_keywords,
              effect.damage_type_codes,
              effect.damage_type_groups,
            );
          }
        }
      }
    }

    return errors;
  }

  validateAgeStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];

    for (const rule of rules) {
      if (rule.type !== 'age') continue;
      const spec = rule.spec as AgeSpec | undefined;
      if (!spec || spec.type !== 'age') {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'возраст должен содержать спеку type age',
        });
        continue;
      }
      const ages = spec.ages ?? [];
      if (ages.length < 1) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'возраст должен содержать хотя бы одну ступень',
        });
        continue;
      }
      const names = new Set<string>();
      for (const stage of ages) {
        const name = stage.name?.trim() ?? '';
        if (!name) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: 'у возрастной ступени должно быть имя',
          });
          continue;
        }
        if (names.has(name)) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: `ступень «${name}» указана несколько раз`,
          });
        }
        names.add(name);
        for (const effect of stage.effects ?? []) {
          if (!effect.characteristic_code) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `ступень «${name}»: у эффекта не указана характеристика`,
            });
          }
        }
      }
    }

    return errors;
  }

  validateSenseStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const statuses = new Set<SenseStatus>(['precise', 'imprecise', 'vague', 'absent']);

    for (const rule of rules) {
      if (rule.type !== 'sense') continue;
      const spec = rule.spec as SenseSpec | undefined;
      if (!spec || spec.type !== 'sense') {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'чувство должно содержать спеку type sense',
        });
        continue;
      }
      if (!statuses.has(spec.status)) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'чувство должно содержать корректный статус',
        });
      }
      if (
        !spec.radius ||
        !Number.isFinite(spec.radius.base) ||
        !Number.isFinite(spec.radius.size) ||
        spec.radius.base < 0
      ) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'чувство должно содержать неотрицательную размерную дальность',
        });
      } else if (spec.status !== 'absent' && spec.radius.base * 2 ** spec.radius.size <= 0) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'активное чувство должно иметь положительную дальность',
        });
      }
      const reveals = Array.isArray(spec.reveals) ? spec.reveals : [];
      if (reveals.length === 0 || reveals.some((item) => !['terrain', 'creatures', 'objects'].includes(item))) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'чувство должно перечислять, что оно раскрывает',
        });
      }
      const coverage = spec.coverage;
      const coverageInvalid =
        coverage !== undefined &&
        (coverage.shape === 'sector'
          ? !Number.isInteger(coverage.angle) || coverage.angle < 1 || coverage.angle > 359
          : coverage.shape !== 'circle' ||
            !Number.isInteger(coverage.angle) ||
            coverage.angle < 1 ||
            coverage.angle > 360);
      if (coverageInvalid) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'чувство должно содержать корректную форму области',
        });
      }
    }

    return errors;
  }

  validateLanguageStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const byCode = new Map(rules.filter((rule) => rule.type === 'language').map((rule) => [rule.code, rule]));

    for (const rule of rules) {
      if (rule.type !== 'language') continue;
      const spec = languageSpecService.resolve(rule.spec);
      if (spec.role !== 'stock' && spec.role !== 'language') {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'язык должен иметь роль stock или language',
        });
      }
      if (!spec.parent_code) continue;
      const parent = byCode.get(spec.parent_code);
      if (!parent) continue;
      const parentSpec = languageSpecService.resolve(parent.spec);
      if (spec.role === 'stock' && parentSpec.role !== 'stock') {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'сток может иметь родителем только сток',
        });
      }
    }

    return errors;
  }

  validateEthnicityStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const byCode = new Map(rules.filter((rule) => rule.type === 'ethnicity').map((rule) => [rule.code, rule]));
    const languages = new Map(rules.filter((rule) => rule.type === 'language').map((rule) => [rule.code, rule]));

    for (const rule of rules) {
      if (rule.type !== 'ethnicity') continue;
      const spec = ethnicitySpecService.resolve(rule.spec);
      if (spec.parent_code) {
        const parent = byCode.get(spec.parent_code);
        if (parent) {
          const parentSpec = ethnicitySpecService.resolve(parent.spec);
          if (spec.role === 'stock' && parentSpec.role !== 'stock') {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: 'сток народности может иметь родителем только сток',
            });
          }
        }
      }
      for (const usage of spec.usages) {
        if (!spec.language_codes.includes(usage.language_code)) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: `письмо языка ${usage.language_code} без этого языка в списке`,
          });
        }
        const language = languages.get(usage.language_code);
        if (!language) continue;
        const allowed = new Set(languageSpecService.resolve(language.spec).script_codes);
        for (const scriptCode of usage.script_codes) {
          if (!allowed.has(scriptCode)) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `письменность ${scriptCode} не из script_codes языка ${usage.language_code}`,
            });
          }
        }
      }
    }

    return errors;
  }

  /** Если польза уклонения задана — целое число. Поле не обязательно. */
  validateWeaponDodgeBenefit(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    for (const rule of rules) {
      if (rule.type !== 'item') continue;
      const item = rule.spec as ItemSpec | undefined;
      if (!item) continue;
      const profiles = [...(item.weapon?.weapon_profiles ?? []), ...(item.shield?.weapon_profiles ?? [])];
      for (const profile of profiles) {
        if (profile.dodge_benefit === undefined) continue;
        if (!Number.isInteger(profile.dodge_benefit)) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: 'польза уклонения должна быть целым числом',
          });
        }
      }
    }

    return errors;
  }

  /** Проверка эффектов магического инструмента у предмета и операции модификатора. */
  validateItemSpellEffects(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    for (const rule of rules) {
      if (rule.type === 'item') {
        const spec = rule.spec as ItemSpec | undefined;
        for (const effect of spec?.spell_effects ?? []) {
          errors.push(...this.instrumentEffectErrors(rule, effect));
        }
      }
      if (rule.type === 'item_modifier') {
        const spec = rule.spec as ItemModifierSpec | undefined;
        for (const operation of spec?.operations ?? []) {
          if (operation.type === 'spell_effect') {
            errors.push(...this.instrumentEffectErrors(rule, operation.effect));
          }
        }
      }
    }

    return errors;
  }

  private instrumentEffectErrors(
    rule: Rule,
    effect: NonNullable<ItemSpec['spell_effects']>[number],
  ): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    const push = (message: string) => errors.push({ ruleCode: rule.code, ruleName: rule.name, message });
    if (!['action_points', 'check_advantage', 'resistance_penetration', 'state_permanence'].includes(effect.type)) {
      push('инструмент поддерживает только ОД, преимущество, фиксированное пробитие и постоянство');

      return errors;
    }
    if (effect.type === 'action_points' && !Number.isInteger(effect.value)) {
      push('эффект ОД инструмента должен быть целым');
    }
    if (effect.type === 'check_advantage') {
      if (!Number.isInteger(effect.value)) push('преимущество инструмента должно быть целым');
      if (effect.source !== undefined && !effect.source.trim()) push('источник преимущества не может быть пустым');
    }
    if (effect.type === 'resistance_penetration') {
      if (!Number.isInteger(effect.value) || effect.value <= 0) {
        push('пробитие инструмента должно быть целым числом больше нуля');
      }
      if (effect.per_step === true) push('инструмент не поддерживает пошаговое пробитие');
    }

    return errors;
  }

  /** Структурная валидация модификатора предмета: цена и применимость консистентны. */
  validateItemModifierStructure(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];

    for (const rule of rules) {
      if (rule.type !== 'item_modifier') continue;
      const spec = rule.spec as ItemModifierSpec | undefined;
      if (!spec) continue;

      if (!spec.type_code?.trim()) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'модификатор должен ссылаться на тип (type_code)',
        });
      }

      const price = spec.price;
      const hasPrice =
        (price?.factor ?? null) !== null ||
        (price?.add_gm ?? null) !== null ||
        (price?.add_gm_per_100g ?? null) !== null ||
        (price?.min_final_gm ?? null) !== null;
      const hasEffect = (spec.effects ?? []).some((effect) => effect.text.trim().length > 0);
      if (!hasPrice && !hasEffect) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'модификатор должен задавать влияние на цену или хотя бы один эффект',
        });
      }

      const applies = spec.applies;
      if (!applies) continue;
      const sets =
        (applies.keyword_all ?? []).length + (applies.keyword_any ?? []).length + (applies.keyword_none ?? []).length;
      if (sets === 0) continue;

      const noneSet = new Set(applies.keyword_none ?? []);
      for (const code of applies.keyword_all ?? []) {
        if (noneSet.has(code)) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: `признак «${code}» одновременно в требуемых и запрещённых`,
          });
        }
      }
    }

    return errors;
  }

  /** Структурная валидация рас: стоимость, пустые/дубли коды, уровни закупки. */
  validateRaceStructure(rules: Rule[]): RaceStructureError[] {
    const errors: RaceStructureError[] = [];

    for (const rule of rules) {
      if (rule.type !== 'race') continue;
      const spec = rule.spec as RaceSpec | undefined;
      if (!spec) continue;

      if (typeof spec.cost_os !== 'number' || !Number.isInteger(spec.cost_os)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'стоимость расы (cost_os) должна быть целым числом',
        });
      }

      const characteristics = spec.characteristics ?? [];
      for (const code of this.duplicateCodes(characteristics.map((c) => c.characteristic_code))) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `характеристика «${code}» указана несколько раз`,
        });
      }
      for (const c of characteristics) {
        const label = c.characteristic_code || 'без кода';
        if (!c.characteristic_code) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'у характеристики не указан код',
          });
        }
        if (c.mode === 'purchased') {
          const costs = (c.purchase ?? []).map((l) => l.cost);
          for (const cost of costs) {
            if (cost < 1) {
              errors.push({
                ruleName: rule.name,
                ruleCode: rule.code,
                message: `уровень закупки «${label}»: стоимость должна быть ≥ 1`,
              });
            }
          }
          for (const cost of this.duplicateCodes(costs.map(String))) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `уровень закупки «${label}»: стоимость ${cost} указана несколько раз`,
            });
          }
        }
        if (this.outOfCharacteristicBaseRange(c.base.base)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `характеристика «${label}»: база вне диапазона (3–5)`,
          });
        }
        for (const level of c.purchase ?? []) {
          if (this.outOfCharacteristicBaseRange(level.value.base)) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `уровень закупки «${label}»: база значения вне диапазона (3–5)`,
            });
          }
        }
      }

      const abilities = spec.abilities ?? [];
      for (const code of this.duplicateAbilityCodes(abilities)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `способность «${code}» указана несколько раз`,
        });
      }
      for (const a of abilities) {
        if (!a.ability_code) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'у способности не указан код',
          });
        }
      }
    }

    return errors;
  }

  /** Форма базы тела: оси, капсула, ориентация и угол. */
  private validateBodyBase(rule: Rule, base: BodyBaseSpec | null): RaceStructureError[] {
    if (!base) return [];

    const errors: RaceStructureError[] = [];
    const push = (message: string): void => {
      errors.push({ ruleName: rule.name, ruleCode: rule.code, message });
    };

    if (base.shape !== 'ellipse' && base.shape !== 'capsule') {
      push(`неизвестная форма базы «${String(base.shape)}»`);

      return errors;
    }
    if (!this.positiveDimension(base.width) || !this.positiveDimension(base.depth)) {
      push('ширина и глубина базы должны быть больше нуля');
    }

    if (base.shape === 'capsule') {
      if (!this.positiveDimension(base.length ?? null)) {
        push('у капсулы должна быть длина больше нуля');
      }
      if (!this.sameDimension(base.width, base.depth)) {
        push('у капсулы глубина должна совпадать с шириной');
      }
      if (base.length && this.lessThan(base.length, base.depth)) {
        push('длина капсулы не может быть меньше глубины');
      }
    } else if (base.length) {
      push('у эллипса не может быть длины');
    }

    if (base.orientation !== 'fixed' && base.orientation !== 'facing') {
      push(`неизвестная ориентация базы «${String(base.orientation)}»`);
    } else if (base.orientation === 'facing') {
      if (base.angle !== null && base.angle !== undefined) {
        push('у базы по взгляду не задаётся угол');
      }
    } else if (!Number.isInteger(base.angle ?? 0) || (base.angle ?? 0) < 0 || (base.angle ?? 0) > 359) {
      push('угол фиксированной базы должен быть целым от 0 до 359');
    }

    return errors;
  }

  private positiveDimension(value: { base: number; size: number } | null | undefined): boolean {
    return !!value && Number.isInteger(value.base) && Number.isInteger(value.size) && value.base > 0;
  }

  private sameDimension(left: { base: number; size: number }, right: { base: number; size: number }): boolean {
    return left.base === right.base && left.size === right.size;
  }

  private lessThan(left: { base: number; size: number }, right: { base: number; size: number }): boolean {
    const scale = Math.min(left.size, right.size);

    return left.base * 2 ** (left.size - scale) < right.base * 2 ** (right.size - scale);
  }

  /** Структурная валидация шаблонов тела и отклонений видов/рас. */
  validateBodyPlanStructure(rules: Rule[]): RaceStructureError[] {
    const errors: RaceStructureError[] = [];
    for (const rule of rules) {
      if (rule.type === 'body_plan') {
        const spec = rule.spec as BodyPlanSpec | undefined;
        if (!spec) continue;
        const codes = (spec.items ?? []).map((item) => item?.item_code);
        for (const code of this.duplicateCodes(codes)) {
          errors.push({ ruleName: rule.name, ruleCode: rule.code, message: `часть тела «${code}» указана дважды` });
        }
        for (const item of spec.items ?? []) {
          if (!item?.item_code) {
            errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'у части тела не указан предмет' });
          }
          if (!Number.isInteger(item?.quantity) || item.quantity < 1) {
            errors.push({
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `у части тела «${item?.item_code || 'без кода'}» количество должно быть целым и больше нуля`,
            });
          }
        }
        errors.push(...this.validateBodyBase(rule, spec.base ?? null));
        continue;
      }

      if (rule.type !== 'race' && rule.type !== 'species') continue;
      const spec = rule.spec as RaceSpec | SpeciesSpec | undefined;
      if (!spec) continue;
      const overrides: BodyItemOverride[] = spec.body_item_overrides ?? [];
      const codes = overrides.map((row) => row?.item_code);
      for (const code of this.duplicateCodes(codes)) {
        errors.push({ ruleName: rule.name, ruleCode: rule.code, message: `отклонение «${code}» указано дважды` });
      }
      for (const row of overrides) {
        if (!row?.item_code) {
          errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'у отклонения не указан предмет' });
        }
        if (!Number.isInteger(row?.quantity) || row.quantity < 0) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `у отклонения «${row?.item_code || 'без кода'}» количество должно быть целым и неотрицательным`,
          });
        }
      }
    }

    return errors;
  }

  /** Структурная валидация видов/подвидов: пустые/дубли кодов способностей. */
  validateSpeciesStructure(rules: Rule[]): RaceStructureError[] {
    const errors: RaceStructureError[] = [];

    for (const rule of rules) {
      if (rule.type !== 'species') continue;
      const spec = rule.spec as SpeciesSpec | undefined;
      if (!spec) continue;

      const abilities = spec.abilities ?? [];
      for (const code of this.duplicateAbilityCodes(abilities)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `способность «${code}» указана несколько раз`,
        });
      }
      for (const a of abilities) {
        if (!a.ability_code) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'у способности не указан код',
          });
        }
      }
    }

    return errors;
  }

  /**
   * Ищет цикл в цепочке видов (species) через parent_race_code. Возвращает строку цикла
   * вида «a → b → a» или null. Расы не участвуют (родитель расы — всегда species).
   */
  findSpeciesCycle(rules: Rule[]): string | null {
    const byCode = new Map<string, Rule>();
    for (const r of rules) {
      if (r.type === 'species') byCode.set(r.code, r);
    }

    const color = new Map<string, number>(); // 0 white, 1 gray, 2 black

    const visit = (code: string, stack: string[]): string | null => {
      const state = color.get(code) ?? 0;
      if (state === 1) {
        const start = stack.indexOf(code);

        return [...stack.slice(start), code].join(' → ');
      }
      if (state === 2) return null;

      color.set(code, 1);
      stack.push(code);

      const rule = byCode.get(code);
      const parent = (rule?.spec as SpeciesSpec | undefined)?.parent_race_code;
      if (parent && byCode.has(parent)) {
        const cycle = visit(parent, stack);
        if (cycle) return cycle;
      }

      stack.pop();
      color.set(code, 2);

      return null;
    };

    for (const code of byCode.keys()) {
      if ((color.get(code) ?? 0) !== 0) continue;
      const cycle = visit(code, []);
      if (cycle) return cycle;
    }

    return null;
  }

  formatSpeciesCycle(cycle: string): string {
    return `Цикл в цепочке видов: ${cycle}`;
  }

  formatLanguageCycle(cycle: string): string {
    return `Цикл в дереве языков: ${cycle}`;
  }

  formatEthnicityCycle(cycle: string): string {
    return `Цикл в дереве народностей: ${cycle}`;
  }

  private abilityTypeFromRule(rule: Rule, keywords: { id: number; code: string }[]): AbilityType | null {
    const spec = rule.spec;
    if (spec && 'type' in spec && spec.type) return spec.type as AbilityType;
    const codes = (rule.keywordIds ?? [])
      .map((id) => keywords.find((t) => t.id === id)?.code)
      .filter((c): c is string => !!c);

    return this.abilitySpec.resolveTypeFromKeywords(codes);
  }

  private collectSpecRefs(rule: Rule, collect: (ref: RefExpectation) => void): void {
    const spec = rule.spec;
    if (!spec || typeof spec !== 'object') return;

    switch (rule.type) {
      case 'item': {
        const item = spec as ItemSpec;
        for (const code of item.special_rule_codes ?? []) {
          collect({ code, type: 'simple' });
        }
        for (const slot of item.block_profile?.resistances ?? []) {
          if (slot.source_code) {
            collect({ code: slot.source_code, type: 'source' });
          }
        }
        for (const profile of item.weapon?.weapon_profiles ?? []) {
          if (!profile.distance || typeof profile.distance !== 'object' || !profile.distance.min) continue;
          this.walkFormula(profile.damage?.formula, 'characteristic', collect);
          if (profile.damage?.damage_type_code) {
            collect({ code: profile.damage.damage_type_code, type: 'damage_type' });
          }
          this.walkFormula(profile.penetration, 'characteristic', collect);
          this.walkFormula(profile.distance.min.value, 'characteristic', collect);
          if (profile.distance.max) {
            this.walkFormula(profile.distance.max.value, 'characteristic', collect);
          }
          if (profile.falloff) {
            this.walkFormula(profile.falloff.value, 'characteristic', collect);
          }
        }
        for (const profile of item.shield?.weapon_profiles ?? []) {
          if (!profile.distance || typeof profile.distance !== 'object' || !profile.distance.min) continue;
          this.walkFormula(profile.damage?.formula, 'characteristic', collect);
          if (profile.damage?.damage_type_code) {
            collect({ code: profile.damage.damage_type_code, type: 'damage_type' });
          }
          this.walkFormula(profile.penetration, 'characteristic', collect);
          this.walkFormula(profile.distance.min.value, 'characteristic', collect);
          if (profile.distance.max) {
            this.walkFormula(profile.distance.max.value, 'characteristic', collect);
          }
          if (profile.falloff) {
            this.walkFormula(profile.falloff.value, 'characteristic', collect);
          }
        }
        for (const slot of item.armor?.defense_slots ?? []) {
          if (slot.source_code) {
            collect({ code: slot.source_code, type: 'source' });
          }
        }
        for (const slot of item.armor?.resistance_slots ?? []) {
          if (slot.damage_type_code) {
            collect({ code: slot.damage_type_code, type: 'damage_type' });
          }
          if (slot.source_code) {
            collect({ code: slot.source_code, type: 'source' });
          }
        }
        for (const limit of item.armor?.characteristic_limits ?? []) {
          if (limit.characteristic_code) {
            collect({ code: limit.characteristic_code, type: 'characteristic' });
          }
          this.walkFormula(limit.limit, 'characteristic', collect);
        }
        break;
      }

      case 'item_modifier': {
        const modifier = spec as ItemModifierSpec;
        if (modifier.type_code) {
          collect({ code: modifier.type_code, type: 'item_modifier_type' });
        }
        for (const code of modifier.applies?.keyword_all ?? []) {
          collect({ code, type: 'keyword' });
        }
        for (const code of modifier.applies?.keyword_any ?? []) {
          collect({ code, type: 'keyword' });
        }
        for (const code of modifier.applies?.keyword_none ?? []) {
          collect({ code, type: 'keyword' });
        }
        for (const effect of modifier.effects ?? []) {
          for (const op of effect.ops ?? []) {
            if (op.type !== 'keyword') continue;
            for (const code of [...(op.add ?? []), ...(op.remove ?? [])]) {
              collect({ code, type: 'keyword' });
            }
          }
        }
        break;
      }

      case 'ability': {
        const ability = spec as AbilitySpec;
        // Группа (type 'group') — контейнер: только ссылка на лимит, без зон/требований/даров.
        if (ability.type === 'group') break;
        if (ability.group_code) {
          collect({ code: ability.group_code, type: 'ability' });
        }
        if (ability.parent_ability_code) {
          collect({ code: ability.parent_ability_code, type: 'ability' });
        }
        for (const zone of Object.keys(ability.zones ?? {})) {
          if (zone) collect({ code: zone, type: 'points' });
        }
        if (ability.granted_budget) {
          if (ability.granted_budget.zone_code) {
            collect({ code: ability.granted_budget.zone_code, type: 'points' });
          }
          for (const code of ability.granted_budget.access) {
            collect({ code, type: 'ability' });
          }
        }
        for (const entry of ability.requirements ?? []) {
          for (const req of entry.requirements ?? []) {
            this.walkRequirements(req, collect);
          }
        }
        for (const entry of ability.grants ?? []) {
          for (const grant of entry.grants ?? []) {
            this.walkGrant(grant, collect);
          }
        }
        if ('action_components' in ability) {
          for (const component of ability.action_components) {
            if (component.type === 'resource' && component.resource_code) {
              collect({ code: component.resource_code, type: 'resource' });
            }
            if (component.type === 'material') {
              if (component.item_code) {
                collect({ code: component.item_code, type: 'item' });
              }
              for (const tag of component.keyword_codes ?? []) {
                collect({ code: tag, type: 'keyword' });
              }
            }
          }
        }
        for (const operation of 'operations' in ability ? (ability.operations ?? []) : []) {
          this.collectOperationRefs(operation, collect);
        }
        for (const effect of 'action_effects' in ability ? (ability.action_effects ?? []) : []) {
          if (effect.type === 'apply_state' && effect.state_code) {
            collect({ code: effect.state_code, type: 'state' });
          }
          if (effect.type === 'action_modifier') {
            if (effect.check?.code) collect({ code: effect.check.code, type: 'check' });
            for (const outcome of effect.effects) {
              if (outcome.type === 'self_damage') {
                collect({ code: outcome.damage_type_code, type: 'damage_type' });
              }
            }
          }
        }
        if ('process' in ability) {
          for (const code of ability.process?.close_state_codes ?? []) {
            collect({ code, type: 'state' });
          }
          for (const step of ability.process?.steps ?? []) {
            for (const cost of step.costs ?? []) {
              if (cost.resource_code) {
                collect({ code: cost.resource_code, type: 'resource' });
              }
            }
            for (const operation of step.operations ?? []) this.collectOperationRefs(operation, collect);
          }
        }
        if (ability.type === 'spell' && ability.spell.damage) {
          collect({ code: ability.spell.damage.damage_type_code, type: 'damage_type' });
          if (ability.spell.damage.power_modify_steps?.length && ability.spell.damage.experience_keyword_code) {
            collect({ code: ability.spell.damage.experience_keyword_code, type: 'keyword' });
          }
        }
        break;
      }

      case 'characteristic': {
        const charSpec = spec as CharacteristicSpec;
        // formula в виде строки "min(memory, reasoning)" — проверяем упомянутые коды
        if (typeof charSpec.formula === 'string') {
          const refs = charSpec.formula.match(/[a-zа-яё][a-zа-яё0-9-]*/gi) ?? [];
          for (const ref of refs) {
            if (ref === 'min' || ref === 'max') continue;
            collect({ code: ref, type: 'characteristic' });
          }
        }
        if (charSpec.base_from?.characteristic_code) {
          collect({ code: charSpec.base_from.characteristic_code, type: 'characteristic' });
        }
        break;
      }

      case 'race': {
        const race = spec as RaceSpec;
        if (race.parent_race_code) {
          collect({ code: race.parent_race_code, type: 'species' });
        }
        for (const c of race.characteristics ?? []) {
          if (c?.characteristic_code) {
            collect({ code: c.characteristic_code, type: 'characteristic' });
          }
        }
        for (const ref of race.abilities ?? []) {
          if (ref?.ability_code) {
            collect({ code: ref.ability_code, type: 'ability' });
          }
        }
        if ('body_plan_code' in race && race.body_plan_code) {
          collect({ code: race.body_plan_code, type: 'body_plan' });
        }
        for (const row of race.body_item_overrides ?? []) {
          if (row?.item_code) {
            collect({ code: row.item_code, type: 'item' });
          }
        }
        break;
      }

      case 'species': {
        const species = spec as SpeciesSpec;
        if (species.parent_race_code) {
          collect({ code: species.parent_race_code, type: 'species' });
        }
        for (const ref of species.abilities ?? []) {
          if (ref?.ability_code) {
            collect({ code: ref.ability_code, type: 'ability' });
          }
        }
        if ('body_plan_code' in species && species.body_plan_code) {
          collect({ code: species.body_plan_code, type: 'body_plan' });
        }
        for (const row of species.body_item_overrides ?? []) {
          if (row?.item_code) {
            collect({ code: row.item_code, type: 'item' });
          }
        }
        break;
      }

      case 'body_plan': {
        const plan = spec as BodyPlanSpec;
        for (const item of plan.items ?? []) {
          if (item?.item_code) {
            collect({ code: item.item_code, type: 'item' });
          }
        }
        break;
      }

      case 'state': {
        const state = spec as StateSpec;
        for (const code of state.action_codes ?? []) {
          collect({ code, type: 'ability' });
        }
        for (const code of state.suppressed_state_codes ?? []) {
          collect({ code, type: 'state' });
        }
        if (state.check_code) {
          collect({ code: state.check_code, type: 'check' });
        }
        if (state.increase_check_code) {
          collect({ code: state.increase_check_code, type: 'check' });
        }
        if (state.death_check_code) {
          collect({ code: state.death_check_code, type: 'check' });
        }
        for (const effect of this.stateEffects(state)) {
          if (effect.type === 'characteristic_modify' && effect.characteristic_code) {
            collect({ code: effect.characteristic_code, type: 'characteristic' });
            for (const code of effect.check_codes ?? []) {
              collect({ code, type: 'check' });
            }
            for (const code of effect.check_keywords ?? []) {
              collect({ code, type: 'keyword' });
            }
            for (const code of effect.damage_type_codes ?? []) {
              collect({ code, type: 'damage_type' });
            }
          }
          if (
            (effect.type === 'resource_limit_modify' || effect.type === 'resource_limit_set') &&
            effect.resource_code
          ) {
            collect({ code: effect.resource_code, type: 'resource' });
          }
          if (effect.type === 'check_advantage') {
            for (const code of effect.characteristic_codes ?? []) {
              collect({ code, type: 'characteristic' });
            }
            for (const code of effect.check_codes ?? []) {
              collect({ code, type: 'check' });
            }
          }
          if (effect.type === 'sense_status' && effect.sense_code) {
            collect({ code: effect.sense_code, type: 'sense' });
          }
          if (effect.type === 'resistance' && effect.damage_type_code) {
            collect({ code: effect.damage_type_code, type: 'damage_type' });
          }
          if (effect.type === 'defense_slot' && effect.target_item_code) {
            collect({ code: effect.target_item_code, type: 'item' });
          }
          if (effect.type === 'damage_over_time') {
            if (effect.damage_type_code) {
              collect({ code: effect.damage_type_code, type: 'damage_type' });
            }
            const decay = effect.decay;
            if (decay && (decay.kind === 'characteristic' || decay.kind === 'check') && decay.characteristic_code) {
              collect({ code: decay.characteristic_code, type: 'characteristic' });
            }
          }
          if (effect.type === 'state_modify') {
            collect({ code: effect.target_state_code, type: 'state' });
            if (effect.value) this.walkFormula(effect.value, 'state', collect);
            if (effect.source_code) collect({ code: effect.source_code, type: 'source' });
          }
        }
        for (const tick of state.ticks ?? []) {
          if (tick.type === 'state_add' || tick.type === 'state_raise' || tick.type === 'state_check') {
            collect({ code: tick.target_state_code, type: 'state' });
          }
          if (tick.type === 'parameter_check' || tick.type === 'state_check') {
            collect({ code: tick.check_code, type: 'check' });
          }
          if (tick.type === 'state_add' || tick.type === 'state_value_step') {
            this.walkFormula(tick.amount, 'state', collect);
          }
          if (tick.type === 'parameter_check' && tick.difficulty) {
            this.walkFormula(tick.difficulty, 'state', collect);
          }
          if (tick.type === 'damage_over_time' && tick.damage_type_code) {
            collect({ code: tick.damage_type_code, type: 'damage_type' });
          }
        }
        for (const list of Object.values(state.ticks_by_code ?? {})) {
          for (const tick of list) {
            if (tick.type === 'state_remove') {
              collect({ code: tick.target_state_code, type: 'state' });
              this.walkFormula(tick.amount, 'state', collect);
            }
          }
        }
        break;
      }

      case 'poison': {
        const poison = spec as PoisonSpec;
        if (poison.damage_type_code) {
          collect({ code: poison.damage_type_code, type: 'damage_type' });
        }
        if (poison.target_state_code) {
          collect({ code: poison.target_state_code, type: 'state' });
        }
        const decay = poison.default_decay;
        if (decay && (decay.kind === 'characteristic' || decay.kind === 'check') && decay.characteristic_code) {
          collect({ code: decay.characteristic_code, type: 'characteristic' });
        }
        break;
      }

      case 'resource': {
        const resource = spec as ResourceSpec;
        for (const adjustment of resource.limit?.adjustments ?? []) {
          this.walkFormula(adjustment.value, 'resource', collect);
          if (adjustment.source_code) {
            collect({ code: adjustment.source_code, type: 'source' });
          }
        }
        break;
      }

      case 'check': {
        const check = spec as CheckSpec;
        if (check.parent_check_code) {
          collect({ code: check.parent_check_code, type: 'check' });
        }
        if (check.characteristic_code) {
          collect({ code: check.characteristic_code, type: 'characteristic' });
        }
        if (check.difficulty_input.kind === 'from_state' && check.difficulty_input.state_code) {
          collect({ code: check.difficulty_input.state_code, type: 'state' });
        }
        for (const outcome of check.outcomes ?? []) {
          if (outcome.state_rule_code) {
            collect({ code: outcome.state_rule_code, type: 'state' });
          }
        }
        break;
      }

      case 'magic_path': {
        const path = spec as MagicPathSpec;
        if (path.check_code) {
          collect({ code: path.check_code, type: 'check' });
        }
        if (path.cast_check_code) {
          collect({ code: path.cast_check_code, type: 'check' });
        }
        if (path.power_characteristic_code) {
          collect({ code: path.power_characteristic_code, type: 'characteristic' });
        }
        if (path.control_characteristic_code) {
          collect({ code: path.control_characteristic_code, type: 'characteristic' });
        }
        for (const included of path.includes_path_codes ?? []) {
          collect({ code: included, type: 'magic_path' });
        }
        break;
      }

      case 'age': {
        const age = spec as AgeSpec;
        for (const stage of age.ages ?? []) {
          for (const effect of stage.effects ?? []) {
            if (effect.characteristic_code) {
              collect({ code: effect.characteristic_code, type: 'characteristic' });
            }
          }
        }
        break;
      }

      case 'language': {
        const language = spec as LanguageSpec;
        if (language.parent_code) {
          collect({ code: language.parent_code, type: 'language' });
        }
        for (const scriptCode of language.script_codes ?? []) {
          collect({ code: scriptCode, type: 'script' });
        }
        break;
      }

      case 'ethnicity': {
        const ethnicity = ethnicitySpecService.resolve(spec);
        if (ethnicity.parent_code) {
          collect({ code: ethnicity.parent_code, type: 'ethnicity' });
        }
        for (const raceCode of ethnicity.race_codes) {
          collect({ code: raceCode, type: 'race' });
        }
        for (const languageCode of ethnicity.language_codes) {
          collect({ code: languageCode, type: 'language' });
        }
        for (const usage of ethnicity.usages) {
          for (const scriptCode of usage.script_codes) {
            collect({ code: scriptCode, type: 'script' });
          }
        }
        break;
      }

      default:
        break;
    }
  }

  private walkFormula(
    node: Formula | null | undefined,
    _expected: ReferenceTargetType,
    collect: (ref: RefExpectation) => void,
  ): void {
    if (!node || typeof node !== 'object') return;
    switch (node.type) {
      case 'characteristic':
        if (node.characteristic_code) collect({ code: node.characteristic_code, type: 'characteristic' });
        break;
      case 'to_scalar':
        this.walkFormula(node.value, _expected, collect);
        break;
      case 'characteristic_size':
      case 'characteristic_size_positive':
      case 'characteristic_floor_div':
        if (node.characteristic_code) collect({ code: node.characteristic_code, type: 'characteristic' });
        break;
      case 'characteristic_size_gap':
        if (node.characteristic_code_from) collect({ code: node.characteristic_code_from, type: 'characteristic' });
        if (node.characteristic_code_to) collect({ code: node.characteristic_code_to, type: 'characteristic' });
        break;
      case 'ability_level':
        if (node.ability_code) collect({ code: node.ability_code, type: 'ability' });
        break;
      case 'actionCharacteristic':
        if (node.characteristic) collect({ code: node.characteristic, type: 'characteristic' });
        break;
      case 'state_field':
        if (node.state_code) collect({ code: node.state_code, type: 'state' });
        break;
      case 'state_total':
        if (node.state_code) collect({ code: node.state_code, type: 'state' });
        break;
      case 'add':
        if ('items' in node) {
          for (const item of node.items) this.walkFormula(item, _expected, collect);
        } else {
          for (const item of node.expressions) this.walkFormula(item, _expected, collect);
        }
        break;
      case 'subtract':
      case 'multiply':
      case 'min':
      case 'max':
        for (const item of node.items) this.walkFormula(item, _expected, collect);
        break;
      case 'floor_div':
        this.walkFormula(node.dividend, _expected, collect);
        this.walkFormula(node.divisor, _expected, collect);
        break;
      case 'clamp':
        this.walkFormula(node.value, _expected, collect);
        if (node.min) this.walkFormula(node.min, _expected, collect);
        if (node.max) this.walkFormula(node.max, _expected, collect);
        break;
      case 'if':
        this.walkFormulaCondition(node.condition, collect);
        this.walkFormula(node.then, _expected, collect);
        this.walkFormula(node.else, _expected, collect);
        break;
      default:
        break;
    }
  }

  private walkFormulaCondition(condition: ScalarCondition, collect: (ref: RefExpectation) => void): void {
    if (condition.type === 'gte') {
      this.walkFormula(condition.left, 'characteristic', collect);
      this.walkFormula(condition.right, 'characteristic', collect);
    }
    if (condition.type === 'state_present') {
      collect({ code: condition.state_code, type: 'state' });
    }
  }

  private collectOperationRefs(operation: ActionOperation, collect: (ref: RefExpectation) => void): void {
    if (operation.type !== 'movement') return;

    for (const constraint of [operation.distance.horizontal, operation.distance.vertical]) {
      if (!constraint) continue;
      this.walkMovementExpression(constraint.min, collect);
      this.walkMovementExpression(constraint.max, collect);
    }
  }

  private walkMovementExpression(expression: MovementDistanceExpression, collect: (ref: RefExpectation) => void): void {
    if (expression.type === 'size_gap_times_step') {
      collect({ code: expression.characteristic_code_from, type: 'characteristic' });
      collect({ code: expression.characteristic_code_to, type: 'characteristic' });
    }
    if (expression.type === 'change_size') this.walkMovementExpression(expression.expression, collect);
    if (expression.type === 'add') {
      for (const child of expression.expressions) this.walkMovementExpression(child, collect);
    }
  }

  private walkRequirements(node: Requirement | undefined, collect: (ref: RefExpectation) => void): void {
    if (!node || typeof node !== 'object') return;
    if (node.type === 'and' || node.type === 'or') {
      if (Array.isArray(node.children)) {
        for (const child of node.children) this.walkRequirements(child, collect);
      }

      return;
    }
    if (node.type === 'has_ability' && node.ability_code) {
      collect({ code: node.ability_code, type: 'ability' });
    }
    if (node.type === 'has_ability_keyword' && node.keyword_code) {
      collect({ code: node.keyword_code, type: 'keyword' });
    }
    if (node.type === 'has_keyword' && node.keyword_code) {
      collect({ code: node.keyword_code, type: 'keyword' });
    }
    if (node.type === 'state_absent' && node.state_code) {
      collect({ code: node.state_code, type: 'state' });
    }
    if (node.type === 'characteristic_value' && node.characteristic_code) {
      collect({ code: node.characteristic_code, type: 'characteristic' });
    }
    if (node.type === 'resource_limit' && node.resource_code) {
      collect({ code: node.resource_code, type: 'resource' });
    }
    if (node.type === 'has_magic_path' && node.path_code) {
      collect({ code: node.path_code, type: 'magic_path' });
    }
    if (node.type === 'magic_path_experience' && node.path_code) {
      collect({ code: node.path_code, type: 'magic_path' });
    }
    if (node.type === 'keyword_experience') {
      for (const keywordCode of node.keyword_codes ?? []) {
        collect({ code: keywordCode, type: 'keyword' });
      }
    }
  }

  /** Все эффекты состояния: базовые плюс каталог `effects_by_code` (проверка схемы, не выбора). */
  private stateEffects(spec: StateSpec): StateEffect[] {
    return [
      ...(spec.effects ?? []),
      ...Object.values(spec.effects_by_code ?? {}).flatMap((list) => (Array.isArray(list) ? list : [])),
    ];
  }

  private walkGrant(grant: Grant | undefined, collect: (ref: RefExpectation) => void): void {
    if (!grant || typeof grant !== 'object') return;
    if (grant.type === 'characteristic' && grant.characteristic_code) {
      collect({ code: grant.characteristic_code, type: 'characteristic' });
    }
    if (grant.type === 'characteristic_modify' && grant.characteristic_code) {
      collect({ code: grant.characteristic_code, type: 'characteristic' });
      this.walkFormula(grant.amount, 'characteristic', collect);
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
      for (const checkCode of grant.check_codes ?? []) {
        collect({ code: checkCode, type: 'check' });
      }
      for (const damageTypeCode of grant.damage_type_codes ?? []) {
        collect({ code: damageTypeCode, type: 'damage_type' });
      }
    }
    if (grant.type === 'process_distance_multiplier' && grant.ability_code) {
      collect({ code: grant.ability_code, type: 'ability' });
    }
    if (grant.type === 'purchase_extension') {
      if (grant.ability_code) collect({ code: grant.ability_code, type: 'ability' });
      if (grant.zone_code) collect({ code: grant.zone_code, type: 'points' });
    }
    if (grant.type === 'resource' && grant.resource_code) {
      collect({ code: grant.resource_code, type: 'resource' });
    }
    if (grant.type === 'resource_limit_change' && grant.resource_code) {
      collect({ code: grant.resource_code, type: 'resource' });
      this.walkFormula(grant.amount, 'resource', collect);
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
    }
    if (grant.type === 'ability' && grant.ability_code) {
      collect({ code: grant.ability_code, type: 'ability' });
    }
    if (grant.type === 'keyword' && grant.keyword_code) {
      collect({ code: grant.keyword_code, type: 'keyword' });
    }
    if (grant.type === 'item' && grant.item_code) {
      collect({ code: grant.item_code, type: 'item' });
    }
    if (grant.type === 'item_modification') {
      if (grant.item_code) collect({ code: grant.item_code, type: 'item' });
      if (grant.modifier_code) collect({ code: grant.modifier_code, type: 'item_modifier' });
    }
    if (grant.type === 'item_recorded_spell') {
      if (grant.item_code) collect({ code: grant.item_code, type: 'item' });
      if (grant.spell_code) collect({ code: grant.spell_code, type: 'ability' });
    }
    if (grant.type === 'magic_path' && grant.path_code) {
      collect({ code: grant.path_code, type: 'magic_path' });
    }
    if (grant.type === 'magic_study') {
      const paths = grant.paths ?? (grant.path_code ? [grant.path_code] : []);
      if (paths !== 'any') {
        for (const pathCode of paths) {
          collect({ code: pathCode, type: 'magic_path' });
        }
      }
    }
    if (grant.type === 'skill_study') {
      for (const abilityCode of grant.ability_codes) {
        collect({ code: abilityCode, type: 'ability' });
      }
    }
    if (grant.type === 'resistance' && grant.damage_type_code) {
      collect({ code: grant.damage_type_code, type: 'damage_type' });
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
    }
    if (grant.type === 'sense_modify' && grant.sense_code) {
      collect({ code: grant.sense_code, type: 'sense' });
      this.walkFormula(grant.amount, 'sense', collect);
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
    }
    if (grant.type === 'state_modify') {
      collect({ code: grant.target_state_code, type: 'state' });
      const formula = grant.value;
      if (formula) this.walkFormula(formula, 'characteristic', collect);
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
    }
    if (grant.type === 'check_efficiency') {
      for (const checkCode of grant.check_codes) {
        collect({ code: checkCode, type: 'check' });
      }
      if (grant.source_code) {
        collect({ code: grant.source_code, type: 'source' });
      }
    }
    if (grant.type === 'purchase_discount') {
      for (const groupCode of grant.group_codes) {
        collect({ code: groupCode, type: 'ability' });
      }
    }
  }

  private amountValue(amount: unknown): number | null {
    if (typeof amount === 'number') return amount;
    if (amount && typeof amount === 'object' && 'base' in amount) {
      const a = amount;

      return typeof a.base === 'number' ? a.base : null;
    }
    if (amount && typeof amount === 'object' && 'type' in amount) {
      if (amount.type === 'chosen') return 1;
      if (amount.type === 'turn' && 'count' in amount && typeof amount.count === 'number') return amount.count;
    }

    return null;
  }

  private hasActionPointCost(costs: { resource_code: string; amount: unknown }[], resourceCode: string): boolean {
    return costs.some((c) => c.resource_code === resourceCode && (this.amountValue(c.amount) ?? 0) >= 1);
  }

  /**
   * Визуальные эффекты способности.
   *
   * Форма описана типами, поэтому проверяем только то, что нельзя поймать
   * компилятором: id из справочника сцены и осмысленные числа. Неизвестный id
   * не роняет правило — сцена его просто пропускает, но редактор обязан
   * предупредить: иначе эффект молча не сработает.
   */
  private validateVfx(rule: Rule, spec: AbilitySpec): { ruleName: string; ruleCode: string; message: string }[] {
    const errors: { ruleName: string; ruleCode: string; message: string }[] = [];
    const effects: SceneVfxSpec[] = 'vfx' in spec ? (spec.vfx ?? []) : [];
    if (effects.length === 0) {
      return errors;
    }

    const known = new Set<string>(SCENE_VFX_EFFECTS.map((effect) => effect.id));
    for (const [index, effect] of effects.entries()) {
      const number = index + 1;
      if (!known.has(effect.effect_id)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект сцены ${number}: неизвестный id «${effect.effect_id}»`,
        });
      }
      if (effect.scale !== undefined && !(Number.isFinite(effect.scale) && effect.scale > 0)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект сцены ${number}: размер должен быть положительным числом`,
        });
      }
      if (effect.delay !== undefined && !(Number.isFinite(effect.delay) && effect.delay >= 0)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект сцены ${number}: задержка не может быть отрицательной`,
        });
      }
    }

    return errors;
  }

  private validateConcomitant(
    rule: Rule,
    spec: AbilitySpec,
    type: AbilityType,
    components: ActionComponent[],
    actionEffects: ActionEffect[],
    turnResourceCode: string,
  ): AbilityStructureError[] {
    const concomitant = 'concomitant' in spec ? spec.concomitant : undefined;
    if (concomitant !== true) return [];
    const errors: AbilityStructureError[] = [];
    if (type !== 'action') {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'сопутствующее действие доступно только типу «действие»',
      });

      return errors;
    }

    const actionPointsCode = turnResourceCode || 'action-points';
    const actionPoints = components.filter(
      (c): c is Extract<ActionComponent, { type: 'resource' }> =>
        c.type === 'resource' && c.resource_code === actionPointsCode,
    );
    if (actionPoints.length === 0) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: `сопутствующее действие требует компонент «${actionPointsCode}»`,
      });
    }
    for (const component of actionPoints) {
      if (!this.isConcomitantCost(component.amount)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'цена сопутствующего действия в ОД должна быть целым числом ≥ 1 или N ходов (count ≥ 1)',
        });
      }
    }
    if (components.some((c) => c.type === 'resource' && c.resource_code !== actionPointsCode)) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'у сопутствующего действия не может быть других ресурсных компонентов',
      });
    }
    if (!actionEffects.some((effect) => effect.type === 'apply_state')) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'сопутствующее действие требует хотя бы один эффект apply_state',
      });
    }

    return errors;
  }

  private isConcomitantCost(amount: unknown): boolean {
    if (typeof amount === 'number') return Number.isInteger(amount) && amount >= 1;
    if (amount && typeof amount === 'object' && 'type' in amount) {
      if (amount.type === 'turn' && 'count' in amount) {
        return typeof amount.count === 'number' && Number.isInteger(amount.count) && amount.count >= 1;
      }
    }

    return false;
  }

  private validateRequirementShape(
    rule: Rule,
    levels: { level: number; requirements: Requirement[] }[],
  ): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    const walk = (node: Requirement): void => {
      if (node.type === 'and' || node.type === 'or') {
        for (const child of node.children ?? []) walk(child);

        return;
      }
      if (node.type === 'state_absent' && !node.state_code.trim()) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'требование state_absent должно указывать состояние',
        });
      }
    };
    for (const level of levels) {
      for (const requirement of level.requirements ?? []) walk(requirement);
    }

    return errors;
  }

  private validateEffectMap(
    rule: Rule,
    map: Record<string, string> | undefined,
    label: string,
  ): AbilityStructureError[] {
    if (!map) return [];
    const errors: AbilityStructureError[] = [];
    const seen = new Set<string>();
    for (const [key, value] of Object.entries(map)) {
      const normalizedKey = key.trim();
      if (!normalizedKey || !String(value ?? '').trim()) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект apply_state: ${label} — ключи и значения не могут быть пустыми`,
        });
      } else if (seen.has(normalizedKey)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект apply_state: ${label} — ключи повторяются`,
        });
      }
      seen.add(normalizedKey);
    }

    return errors;
  }

  private duplicateCodes(codes: (string | null | undefined)[]): string[] {
    const seen = new Set<string>();
    const dups = new Set<string>();
    for (const c of codes) {
      if (!c) continue;
      if (seen.has(c)) dups.add(c);
      seen.add(c);
    }

    return Array.from(dups);
  }

  /**
   * Дубли кодов способностей расы/вида, игнорируя валидный паттерн «бесплатно + доступна
   * покупка»: две записи одного ability_code, различающиеся по automatic (одна true, одна false).
   * Настоящий дубль (одна и та же семантика) остаётся ошибкой.
   */
  private duplicateAbilityCodes(abilities: { ability_code?: string | null; automatic?: boolean }[]): string[] {
    const byCode = new Map<string, boolean[]>();
    for (const a of abilities) {
      if (!a.ability_code) continue;
      const list = byCode.get(a.ability_code) ?? [];
      list.push(a.automatic === true);
      byCode.set(a.ability_code, list);
    }

    const dups: string[] = [];
    for (const [code, flags] of byCode) {
      if (flags.length < 2) continue;
      const hasAuto = flags.some((f) => f);
      const hasManual = flags.some((f) => !f);
      // Валидный паттерн «бесплатно + дозакупка»: одна automatic, другая нет.
      if (hasAuto && hasManual && flags.length === 2) continue;
      dups.push(code);
    }

    return dups;
  }

  private outOfCharacteristicBaseRange(base: number): boolean {
    return !Number.isInteger(base) || base < 3 || base > 5;
  }

  private validateActionOperations(
    rule: Rule,
    operations: ActionOperation[],
  ): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    for (const operation of operations) {
      if (operation.type === 'movement') {
        if (!operation.distance.horizontal && !operation.distance.vertical) {
          errors.push({
            ruleCode: rule.code,
            ruleName: rule.name,
            message: 'движение должно иметь компонентную дистанцию',
          });
        }
        for (const direction of operation.allowedDirections.horizontal) {
          if (!['front', 'flank', 'rear'].includes(direction)) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `недопустимое горизонтальное направление «${direction}»`,
            });
          }
        }
        for (const direction of operation.allowedDirections.vertical) {
          if (!['up', 'down'].includes(direction)) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: `недопустимое вертикальное направление «${direction}»`,
            });
          }
        }
        for (const constraint of [operation.distance.horizontal, operation.distance.vertical]) {
          if (!constraint) continue;
          if (this.compareExpressions(constraint.min, constraint.max) > 0) {
            errors.push({
              ruleCode: rule.code,
              ruleName: rule.name,
              message: 'минимум дистанции не может быть больше максимума',
            });
          }
        }
      }
      if (operation.type === 'turn' && (!Number.isInteger(operation.maxDegrees) || operation.maxDegrees < 0)) {
        errors.push({
          ruleCode: rule.code,
          ruleName: rule.name,
          message: 'максимальный поворот должен быть неотрицательным целым числом',
        });
      }
    }

    return errors;
  }

  private validateSpellContract(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    const spell = 'spell' in spec ? spec.spell : undefined;
    if (!spell) {
      errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'заклинание требует спеку spell' });

      return errors;
    }
    if (this.hasOwn(spell, 'difficulty')) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'сложность сотворения не является свойством заклинания',
      });
    }
    if (spell.resisted_by_magic !== undefined && typeof spell.resisted_by_magic !== 'boolean') {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'resisted_by_magic должен быть булевым',
      });
    }
    const targeting =
      spell.targeting ?? ('hit_resolution' in spec && spec.hit_resolution?.type === 'auto' ? 'entity' : 'none');
    if (targeting === 'entity' && spell.resisted_by_magic !== true) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'целевое заклинание требует resisted_by_magic: true',
      });
    }
    if (targeting === 'area') {
      if (!spell.area) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'площадное заклинание требует форму area',
        });
      } else {
        if (spell.area.shape !== 'cone') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'форма площади пока только cone',
          });
        }
        if (!spell.area.size || !['power', 'sustain_power', 'control', 'parameter'].includes(spell.area.size.from)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'размер площади требует источник величины',
          });
        }
        if (spell.area.size?.from === 'parameter' && !spell.area.size.parameter_code) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'размер площади по параметру требует parameter_code',
          });
        }
      }
    } else if (spell.area) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'area задаётся только при targeting: area',
      });
    }
    if (!spell.power) {
      errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'заклинание требует мощь' });
    } else {
      errors.push(...this.validateSpellValue(rule, spec, spell.power, 'мощь'));
    }
    if (!spell.control) {
      errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'заклинание требует контроль' });
    } else {
      errors.push(...this.validateSpellValue(rule, spec, spell.control, 'контроль'));
    }
    errors.push(...this.validateSpellDuration(rule, spec, spell.duration));
    errors.push(...this.validateHitResolution(rule, 'hit_resolution' in spec ? spec.hit_resolution : undefined));
    errors.push(...this.validateSpellDamage(rule, spell.damage));

    return errors;
  }

  private validateSpellUpgrade(rule: Rule, spec: AbilitySpec, rules: Rule[]): AbilityStructureError[] {
    if (spec.type === 'group' || !spec.spell_upgrade) return [];
    const errors: AbilityStructureError[] = [];
    const upgrade = spellUpgradeNormalizer.normalize(spec.spell_upgrade, spec.parent_ability_code ?? null);
    const scope = upgrade.scope;

    if (scope.spell === 'parent' && !spec.parent_ability_code) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'родительское улучшение требует родителя-заклинание',
      });
    }
    if (scope.spell === 'code' && !scope.code) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'улучшение конкретного заклинания требует код заклинания',
      });
    }
    if (spec.parent_ability_code && scope.spell !== 'any' && scope.spell !== 'code') {
      const parent = rules.find((entry) => entry.code === spec.parent_ability_code && entry.type === 'ability');
      const parentSpec = parent?.spec as AbilitySpec | undefined;
      if (!parentSpec || parentSpec.type !== 'spell') {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'модификатор каста требует родителя-заклинание',
        });
      }
    }
    if (upgrade.effects.length === 0) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'улучшение каста требует хотя бы один эффект',
      });

      return errors;
    }
    if (upgrade.activation === 'passive') {
      const only = upgrade.effects[0];
      if (upgrade.effects.length !== 1 || only.type !== 'charge_cap') {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'пассивный пакет содержит только потолок зарядов',
        });
      }
    } else if (upgrade.effects.some((effect) => effect.type === 'charge_cap')) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'потолок зарядов допустим только в пассивном пакете',
      });
    }

    if (upgrade.steps) {
      if (upgrade.steps.max != null && (!Number.isInteger(upgrade.steps.max) || upgrade.steps.max < 1)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'предел шагов улучшения должен быть целым числом больше нуля',
        });
      }
      const requiredPower = upgrade.steps.required_power_per_step ?? 0;
      if (!Number.isInteger(requiredPower) || requiredPower < 0) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'Требуемая мощь за шаг должна быть целой и неотрицательной',
        });
      }
    }

    errors.push(...this.validateSpellCastEffects(rule, upgrade));

    return errors;
  }

  private validateSpellCastEffects(
    rule: Rule,
    upgrade: ReturnType<typeof spellUpgradeNormalizer.normalize>,
  ): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    const unique = new Set<string>();
    for (const effect of upgrade.effects) {
      if (
        ['range', 'resource_spend', 'chain', 'charge_cap', 'state_permanence'].includes(effect.type) &&
        unique.has(effect.type)
      ) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `эффект ${effect.type} не повторяется в пакете`,
        });
      }
      unique.add(effect.type);

      if (effect.type === 'action_points' && !Number.isInteger(effect.value)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'дельта ОД улучшения должна быть целой',
        });
      }
      if (effect.type === 'check_advantage') {
        if (!Number.isInteger(effect.value)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'преимущество сотворения должно быть целым',
          });
        }
        if (effect.source !== undefined && !effect.source.trim()) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'источник преимущества не может быть пустым',
          });
        }
      }
      if (effect.type === 'resistance_penetration') {
        if (!Number.isInteger(effect.value) || effect.value <= 0) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'пробивание сопротивления должно быть целым числом больше нуля',
          });
        }
        if (effect.per_step === true && !upgrade.steps) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'пошаговое пробитие требует блок steps',
          });
        }
      }
      if (effect.type === 'range') {
        if (!Number.isInteger(effect.power_per_step) || effect.power_per_step < 1) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'дальность требует целую прибавку мощи за шаг ≥ 1',
          });
        }
        if (!Number.isInteger(effect.control_base) || effect.control_base < 0) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'дальность требует целую добавку контроля ≥ 0',
          });
        }
      }
      if (effect.type === 'resource_spend') {
        if (effect.resource_kind !== 'item_mana') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'заём поддерживает только ману предмета',
          });
        }
        if (!Number.isInteger(effect.power_per_spend) || effect.power_per_spend < 1) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'заём требует целую прибавку мощи ≥ 1',
          });
        }
        if (!Number.isInteger(effect.control_per_spend) || effect.control_per_spend > 0) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'заём требует целый штраф контроля ≤ 0',
          });
        }
        if (upgrade.effects.some((entry) => entry.type === 'resistance_penetration' || entry.type === 'range')) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'заём не сочетается с пробитием или дальностью',
          });
        }
      }
      if (effect.type === 'chain') {
        if (!Number.isInteger(effect.damage_size_per_hop) || effect.damage_size_per_hop < 1) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'цепь требует снижение урона на целый размер ≥ 1',
          });
        }
        if (!Number.isInteger(effect.min.base) || !Number.isInteger(effect.min.size)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'порог цепи должен быть размерным числом',
          });
        }
        if (effect.retarget !== 'from_last_hit') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'цепь считает дистанцию от последнего попадания',
          });
        }
        if (effect.same_target !== 'via_other') {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'цепь бьёт ту же цель только через другую',
          });
        }
      }
    }

    return errors;
  }

  private validateStrikeUpgrade(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    if (spec.type === 'group' || !spec.strike_upgrade) return [];
    const errors: AbilityStructureError[] = [];
    const upgrade = spec.strike_upgrade;
    if (!upgrade.exclusive_group.trim()) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'улучшение удара требует группу взаимоисключения',
      });
    }
    if (!upgrade.modes.length) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'улучшение удара требует хотя бы один режим',
      });
    }
    const seen = new Set<string>();
    for (const mode of upgrade.modes) {
      if (!mode.code.trim() || !mode.label.trim()) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'режим улучшения удара требует код и подпись',
        });
      }
      if (seen.has(mode.code)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `код режима улучшения удара «${mode.code}» повторяется`,
        });
      }
      seen.add(mode.code);
      if (!Number.isInteger(mode.injury_check_advantage)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'преимущество режима улучшения удара должно быть целым',
        });
      }
    }
    if (upgrade.requires_physiology !== undefined && upgrade.requires_physiology !== true) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'ворота физиологии улучшения удара — только true',
      });
    }

    return errors;
  }

  private validateStrikeManeuver(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    if (spec.type === 'group' || !spec.strike_maneuver) return [];
    const errors: AbilityStructureError[] = [];
    const maneuver = spec.strike_maneuver;
    if (!Number.isInteger(maneuver.min_success) || maneuver.min_success < 1) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'порог РУ манёвра должен быть целым и не меньше 1',
      });
    }
    if (
      maneuver.min_weapon_mastery !== undefined &&
      (!Number.isInteger(maneuver.min_weapon_mastery) || maneuver.min_weapon_mastery < 1)
    ) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'мастерство оружия манёвра должно быть целым и не меньше 1',
      });
    }
    errors.push(...this.validateManeuverEffects(rule, maneuver.effects, 'манёвр'));

    return errors;
  }

  private validateManeuverBoost(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    if (spec.type === 'group' || !spec.maneuver_boost) return [];
    const errors: AbilityStructureError[] = [];
    const boost = spec.maneuver_boost;
    if (!boost.maneuvers.length) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'усиление манёвра требует хотя бы один манёвр',
      });
    }
    if (boost.maneuvers.some((code) => !code.trim())) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'код усиливаемого манёвра не может быть пустым',
      });
    }
    if (new Set(boost.maneuvers).size !== boost.maneuvers.length) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'коды усиливаемых манёвров повторяются',
      });
    }
    if (!Number.isInteger(boost.min_success) || boost.min_success < 1) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'порог РУ усиления должен быть целым и не меньше 1',
      });
    }
    if (
      boost.min_weapon_mastery !== undefined &&
      (!Number.isInteger(boost.min_weapon_mastery) || boost.min_weapon_mastery < 1)
    ) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'мастерство оружия усиления должно быть целым и не меньше 1',
      });
    }
    const seen = new Set<string>();
    for (const selector of boost.replaces ?? []) {
      const key = `${selector.kind}:${selector.state}`;
      if (!selector.state.trim()) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'заменяемый эффект усиления требует состояние',
        });
      } else if (seen.has(key)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'заменяемые эффекты усиления повторяются',
        });
      }
      seen.add(key);
    }
    errors.push(...this.validateManeuverEffects(rule, boost.effects, 'усиление манёвра'));

    return errors;
  }

  private validateManeuverEffects(
    rule: Rule,
    effects: { kind: string; state: string; amount: number }[],
    label: string,
  ): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    if (!effects.length) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: `${label} требует хотя бы один эффект`,
      });
    }
    for (const effect of effects) {
      if (effect.kind !== 'state') {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label}: неизвестный вид эффекта «${effect.kind}»`,
        });
      }
      if (!effect.state.trim()) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label}: эффект требует состояние`,
        });
      }
      if (!Number.isInteger(effect.amount) || effect.amount < 1) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label}: значение эффекта должно быть целым и не меньше 1`,
        });
      }
    }

    return errors;
  }

  private validateSpellDamage(rule: Rule, damage: SpellDamage | undefined): AbilityStructureError[] {
    if (!damage) return [];
    const errors: AbilityStructureError[] = [];
    if (!damage.damage_type_code?.trim()) {
      errors.push({ ruleName: rule.name, ruleCode: rule.code, message: 'урон заклинания требует тип урона' });
    }
    const steps = damage.power_modify_steps ?? [];
    if (steps.length > 0 && !damage.experience_keyword_code?.trim()) {
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message: 'урон заклинания требует keyword опыта',
      });
    }
    const seen = new Set<number>();
    for (const step of steps) {
      if (!Number.isInteger(step.min_experience) || step.min_experience < 0) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'порог опыта урона должен быть неотрицательным целым',
        });
      }
      if (!Number.isInteger(step.modify)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'сдвиг мощи урона должен быть целым',
        });
      }
      if (seen.has(step.min_experience)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `порог опыта урона ${step.min_experience} задан дважды`,
        });
      }
      seen.add(step.min_experience);
    }

    if (damage.falloff) {
      if (!Number.isInteger(damage.falloff.free_ipari) || damage.falloff.free_ipari < 0) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'бесплатная дистанция falloff должна быть неотрицательным целым',
        });
      }
      if (!Number.isInteger(damage.falloff.size_per_extra_ipari) || damage.falloff.size_per_extra_ipari < 1) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'снижение falloff должно быть целым размером ≥ 1',
        });
      }
      if (!Number.isInteger(damage.falloff.min.base) || !Number.isInteger(damage.falloff.min.size)) {
        errors.push({
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'порог falloff должен быть размерным числом',
        });
      }
    }

    return errors;
  }

  private validateSpellValue(
    rule: Rule,
    spec: AbilitySpec,
    value: SpellValue,
    label: string,
    minimum: DimensionalNumberValue = { base: 3, size: -1 },
  ): AbilityStructureError[] {
    const belowMinimum = (candidate: DimensionalNumberValue): boolean =>
      new DimensionalNumber(candidate).compare(new DimensionalNumber(minimum)) < 0;

    if (this.isSpellParameterValue(value)) {
      const parameter =
        'parameters' in spec ? spec.parameters?.find((entry) => entry.code === value.parameter_code) : undefined;
      if (!parameter) {
        return [
          {
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `${label} ссылается на отсутствующий параметр «${value.parameter_code}»`,
          },
        ];
      }
      for (const bound of [parameter.min, parameter.max]) {
        if (!this.isDimensionalNumberValue(bound)) continue;
        if (belowMinimum(bound)) {
          return [
            {
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `${label}: граница параметра «${value.parameter_code}» не может быть меньше 3↓`,
            },
          ];
        }
        if (bound.base < 3 || bound.base > 5) {
          return [
            {
              ruleName: rule.name,
              ruleCode: rule.code,
              message: `${label}: база параметра «${value.parameter_code}» должна быть от 3 до 5`,
            },
          ];
        }
      }

      return [];
    }
    if (!this.isDimensionalNumberValue(value)) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label} должна быть размерным значением или параметром`,
        },
      ];
    }
    if (belowMinimum(value)) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label} не может быть меньше 3↓`,
        },
      ];
    }
    if (value.base < 3 || value.base > 5) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: `${label}: база размерного значения должна быть от 3 до 5`,
        },
      ];
    }

    return [];
  }

  private validateSpellDuration(
    rule: Rule,
    spec: AbilitySpec,
    duration: SpellDuration | undefined,
  ): AbilityStructureError[] {
    if (!duration) {
      return [{ ruleName: rule.name, ruleCode: rule.code, message: 'заклинание требует длительность' }];
    }
    if (this.hasOwn(duration, 'difficulty')) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'длительность не хранит сложность сотворения',
        },
      ];
    }
    if (duration.type === 'refreshable') {
      if (duration.action_cost === undefined || duration.action_cost === null) {
        return [{ ruleName: rule.name, ruleCode: rule.code, message: 'обновляемая длительность требует стоимость ОД' }];
      }

      return [];
    }
    if (duration.type === 'lingering' && 'action_cost' in duration) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'длительное не тратит ОД на длительность',
        },
      ];
    }
    if (duration.type === 'sustained') {
      if (!duration.power) {
        return [{ ruleName: rule.name, ruleCode: rule.code, message: 'поддержание требует свою мощь' }];
      }

      return this.validateSpellValue(rule, spec, duration.power, 'мощь поддержания');
    }

    return [];
  }

  private validateHitResolution(rule: Rule, resolution: HitResolution | undefined): AbilityStructureError[] {
    if (!resolution) {
      return [{ ruleName: rule.name, ruleCode: rule.code, message: 'заклинание требует hit_resolution' }];
    }
    if (resolution.type === 'auto' && (!Number.isInteger(resolution.rating) || resolution.rating < 1)) {
      return [
        {
          ruleName: rule.name,
          ruleCode: rule.code,
          message: 'автопопадание задаёт целое РУ атаки ≥ 1',
        },
      ];
    }

    return [];
  }

  /**
   * Проверяет дополнительный бюджет и грант продления покупки: положительные
   * значения, существование параметра и доступность карточек с положительной ценой.
   */
  private validateGrantedBudget(rule: Rule, spec: AbilitySpec, rules: Rule[]): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    if (spec.type === 'group') return errors;
    const byCode = new Map(rules.map((entry) => [entry.code, entry]));
    const push = (message: string) =>
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message,
      });

    const budget = spec.granted_budget;
    if (budget) {
      if (!budget.zone_code) push('дополнительный бюджет должен указывать зону');
      if (!(budget.total > 0)) push('объём дополнительного бюджета должен быть положительным');
      for (const code of budget.access) {
        const target = byCode.get(code);
        if (target?.type !== 'ability') {
          push(`доступная из дополнительного бюджета карточка «${code}» не является способностью`);
          continue;
        }
        if (!this.hasPositiveBasePrice(target.spec as AbilitySpec | undefined)) {
          push(`доступная из дополнительного бюджета карточка «${code}» должна иметь положительную базовую цену`);
        }
      }
    }

    for (const entry of spec.grants ?? []) {
      for (const grant of entry.grants ?? []) {
        if (grant.type !== 'purchase_extension') continue;
        if (!grant.ability_code) push('продление покупки должно указывать способность');
        if (!grant.zone_code) push('продление покупки должно указывать зону');
        if (grant.extra_levels !== undefined && !(grant.extra_levels > 0)) {
          push('число уровней продления должно быть положительным');
        }
        if (!(grant.per_unit > 0)) push('цена уровня продления должна быть положительной');
        const target = byCode.get(grant.ability_code);
        if (target?.type === 'ability') {
          const targetSpec = target.spec as AbilitySpec | undefined;
          const parameters = targetSpec && targetSpec.type !== 'group' ? targetSpec.parameters : undefined;
          if (!parameters?.some((parameter) => parameter.code === grant.parameter_code)) {
            push(`параметр «${grant.parameter_code}» отсутствует у способности «${grant.ability_code}»`);
          }
        }
      }
    }

    return errors;
  }

  /** Коды `lineage_access` / `lineage_modify` и числовые правки родословной. */
  private validateLineageGrants(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    if (spec.type === 'group') return errors;
    const push = (message: string) =>
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message,
      });
    const checkCodes = (codes: unknown, owner: string): void => {
      if (!Array.isArray(codes)) {
        push(`${owner}: коды должны быть списком`);

        return;
      }
      if (codes.some((code) => typeof code !== 'string' || code.trim() === '')) {
        push(`${owner}: коды не могут быть пустыми`);
      }
      if (new Set(codes).size !== codes.length) push(`${owner}: коды повторяются`);
    };
    const checkNumber = (value: unknown, field: string, min: number): void => {
      if (value === undefined) return;
      if (typeof value !== 'number' || !(value >= min)) push(`lineage_modify: ${field} должен быть ≥ ${min}`);
    };

    for (const entry of spec.grants ?? []) {
      for (const grant of entry.grants ?? []) {
        if (grant.type === 'lineage_access') {
          checkCodes(grant.codes, 'lineage_access');
          continue;
        }
        if (grant.type !== 'lineage_modify') continue;
        checkNumber(grant.x, 'x', 1);
        checkNumber(grant.n, 'n', 1);
        checkNumber(grant.t, 't', 0);
        checkNumber(grant.x_add, 'x_add', 0);
        checkNumber(grant.n_factor, 'n_factor', 1);
        if (grant.x !== undefined && grant.x_add !== undefined) {
          push('lineage_modify: x и x_add взаимоисключают друг друга');
        }
        if (grant.n !== undefined && grant.n_factor !== undefined) {
          push('lineage_modify: n и n_factor взаимоисключают друг друга');
        }
        if (grant.codes !== undefined) checkCodes(grant.codes, 'lineage_modify');
      }
    }

    return errors;
  }

  /** Скидка на покупку: группы существуют и являются group-правилами, доля в (0, 1]. */
  private validatePurchaseDiscountGrants(rule: Rule, spec: AbilitySpec, rules: Rule[]): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    if (spec.type === 'group') return errors;
    const push = (message: string) =>
      errors.push({
        ruleName: rule.name,
        ruleCode: rule.code,
        message,
      });
    const byCode = new Map(rules.map((item) => [item.code, item]));

    for (const entry of spec.grants ?? []) {
      for (const grant of entry.grants ?? []) {
        if (grant.type !== 'purchase_discount') continue;
        const codes: unknown = grant.group_codes;
        if (!Array.isArray(codes)) {
          push('purchase_discount: группы должны быть списком');
        } else {
          if (codes.length === 0) push('purchase_discount: укажите хотя бы одну группу');
          if (codes.some((code) => typeof code !== 'string' || code.trim() === '')) {
            push('purchase_discount: коды групп не могут быть пустыми');
          }
          if (new Set(codes).size !== codes.length) push('purchase_discount: коды групп повторяются');
          for (const code of codes) {
            if (typeof code !== 'string' || code.trim() === '') continue;
            const target = byCode.get(code);
            if (!target) {
              push(`purchase_discount: группа «${code}» не найдена`);

              continue;
            }
            if (target.type !== 'ability') {
              push(`purchase_discount: «${code}» не является способностью-группой`);

              continue;
            }
            const targetSpec = target.spec as AbilitySpec | undefined;
            if (targetSpec?.type !== 'group') {
              push(`purchase_discount: «${code}» не является группой`);
            }
          }
        }
        if (typeof grant.positive_only !== 'boolean') {
          push('purchase_discount: positive_only должен быть boolean');
        }
        if (typeof grant.fraction !== 'number' || !(grant.fraction > 0) || grant.fraction > 1) {
          push('purchase_discount: доля должна быть числом в диапазоне (0, 1]');
        }
      }
    }

    return errors;
  }

  private validateInjuryThresholds(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    const errors: AbilityStructureError[] = [];
    if (spec.type === 'group') return errors;

    for (const entry of spec.grants ?? []) {
      for (const grant of entry.grants ?? []) {
        if (grant.type !== 'injury_threshold_adjust') continue;
        if (!MAIM_THRESHOLD_KEYS.includes(grant.threshold)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `неизвестный порог увечья «${String(grant.threshold)}»`,
          });
        }
        if (!Number.isInteger(grant.amount)) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: 'сдвиг порога увечья должен быть целым',
          });
        }
      }
    }

    return errors;
  }

  private hasPositiveBasePrice(spec: AbilitySpec | undefined): boolean {
    if (!spec || spec.type === 'group') return false;

    return Object.values(spec.zones ?? {}).some((cost) => {
      if (!cost || cost.kind === 'automatic') return false;
      if (cost.kind === 'array') return cost.levels_cost.some((value) => value > 0);
      if (cost.kind === 'progression') return cost.base_cost > 0 || cost.step > 0;
      if (cost.kind === 'parameter') return cost.per_unit > 0;
      if (cost.kind === 'parameter_table') return Object.values(cost.costs).some((value) => value > 0);

      return Object.values(cost.tables).some((values) => Object.values(values).some((value) => value > 0));
    });
  }

  private validateParameterBounds(rule: Rule, spec: AbilitySpec): AbilityStructureError[] {
    if (!('parameters' in spec) || spec.parameters === undefined) {
      return [];
    }

    const errors: AbilityStructureError[] = [];
    for (const parameter of spec.parameters) {
      for (const [field, value] of [
        ['default', parameter.default],
        ['min', parameter.min],
        ['max', parameter.max],
      ] as const) {
        if (value === undefined) continue;
        const pair = this.isDimensionalNumberValue(value);
        const integer = typeof value === 'number' && Number.isInteger(value);
        if (parameter.kind === 'scalar' && !integer) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `параметр «${parameter.code}».${field} должен быть целым (kind scalar)`,
          });
        }
        if (parameter.kind === 'dimensional' && !pair) {
          errors.push({
            ruleName: rule.name,
            ruleCode: rule.code,
            message: `параметр «${parameter.code}».${field} должен быть размерным числом (kind dimensional)`,
          });
        }
      }
    }

    return errors;
  }

  private isSpellParameterValue(value: SpellValue): value is { type: 'parameter'; parameter_code: string } {
    return typeof value === 'object' && 'type' in value && value.type === 'parameter';
  }

  private isDimensionalNumberValue(value: unknown): value is DimensionalNumberValue {
    return (
      typeof value === 'object' &&
      value !== null &&
      'base' in value &&
      'size' in value &&
      typeof value.base === 'number' &&
      typeof value.size === 'number'
    );
  }

  private hasOwn(value: object, key: string): boolean {
    return Object.prototype.hasOwnProperty.call(value, key);
  }

  private compareExpressions(left: MovementDistanceExpression, right: MovementDistanceExpression): number {
    if (left.type === 'steps' && right.type === 'steps') return left.count - right.count;

    return 0;
  }
}
