import type { AbilityParameter } from '@/modules/Roleplay/Rule/Dto/Ability/AbilityParameter';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { ItemSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemSpec';
import type { ResourceSpec } from '@/modules/Roleplay/Rule/Dto/ResourceSpec';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const SCALAR_TYPES = new Set([
  'fixed',
  'parameter',
  'parameter_floor_div',
  'ability_level',
  'to_scalar',
  'characteristic_size',
  'characteristic_size_positive',
  'characteristic_size_gap',
  'characteristic_floor_div',
  'state_field',
  'target_field',
  'state_total',
  'item_mana',
  'add',
  'subtract',
  'multiply',
  'floor_div',
  'min',
  'max',
  'clamp',
  'if',
]);

const DIMENSIONAL_TYPES = new Set([
  'fixed',
  'dimensional',
  'literal',
  'from_scalar',
  'characteristic',
  'parameter',
  'actionCharacteristic',
  'max',
  'min',
]);

/**
 * Проверка Formula при сохранении правила: kind поля, делитель и kind параметра.
 */
export class FormulaValidationService {
  validate(rules: Rule[]): { ruleCode: string; ruleName: string; message: string }[] {
    const errors: { ruleCode: string; ruleName: string; message: string }[] = [];
    for (const rule of rules) {
      if (rule.type === 'ability') this.validateAbility(rule, errors);
      if (rule.type === 'item') this.validateItem(rule, errors);
      if (rule.type === 'resource') this.validateResource(rule, errors);
      if (rule.type === 'state') this.validateStateDecay(rule, errors);
      if (rule.type === 'poison') this.validatePoisonDecay(rule, errors);
    }

    return errors;
  }

  private validateAbility(rule: Rule, errors: { ruleCode: string; ruleName: string; message: string }[]): void {
    const spec = rule.spec as AbilitySpec | undefined;
    if (!spec || spec.type === 'group') return;
    const parameters = spec.parameters;
    for (const parameter of parameters ?? []) {
      if (parameter.kind !== 'scalar' && parameter.kind !== 'dimensional') {
        errors.push(this.error(rule, `у параметра «${parameter.code}» не объявлен kind`));
      }
    }
    for (const level of spec.grants ?? []) {
      for (const grant of level.grants ?? []) this.validateGrant(rule, grant, parameters, errors);
    }
  }

  private validateGrant(
    rule: Rule,
    grant: Grant,
    parameters: AbilityParameter[] | undefined,
    errors: { ruleCode: string; ruleName: string; message: string }[],
  ): void {
    if (
      grant.type === 'characteristic_modify' ||
      grant.type === 'resource_limit_change' ||
      grant.type === 'sense_modify'
    ) {
      const problem = this.scalarProblem(grant.amount, parameters);
      if (problem) errors.push(this.error(rule, problem));
    }
    if (grant.type === 'state_modify') {
      const formula = grant.value;
      if (formula) {
        const problem = this.scalarProblem(formula, parameters);
        if (problem) errors.push(this.error(rule, problem));
      }
    }
    if (grant.type === 'magic_study' && typeof grant.max_cost !== 'number') {
      const problem = this.scalarProblem(grant.max_cost, parameters);
      if (problem) errors.push(this.error(rule, problem));
    }
    if (grant.type === 'resistance' && grant.value && typeof grant.value === 'object' && 'type' in grant.value) {
      const type = this.nodeType(grant.value);
      const problem =
        type === 'parameter' && 'per_unit' in grant.value
          ? this.scalarProblem(grant.value, parameters)
          : 'сопротивление допускает только скалярный параметр';
      if (problem) errors.push(this.error(rule, problem));
    }
  }

  private validateItem(rule: Rule, errors: { ruleCode: string; ruleName: string; message: string }[]): void {
    const item = rule.spec as ItemSpec | undefined;
    if (!item) return;
    const profiles = [...(item.weapon?.weapon_profiles ?? []), ...(item.shield?.weapon_profiles ?? [])];
    for (const profile of profiles) {
      const distance = (profile as { distance?: { min?: unknown; max?: unknown } }).distance;
      if (!distance || typeof distance !== 'object' || !distance.min || typeof distance.min !== 'object') {
        errors.push(this.error(rule, 'профиль без distance {min,max}: старый формат не поддерживается'));
        continue;
      }
      if (profile.falloff !== undefined && profile.falloff !== null) {
        const falloff = profile.falloff as { value?: unknown };
        if (!falloff || typeof falloff !== 'object' || !('value' in falloff)) {
          errors.push(this.error(rule, 'falloff должен быть DistanceValue {type,value}'));
          continue;
        }
      }
      const distanceFormulas = [
        profile.distance.min.value,
        profile.distance.max?.value,
        profile.falloff?.value,
        profile.damage?.formula,
        profile.penetration,
      ];
      for (const formula of distanceFormulas) {
        if (!formula) continue;
        const problem = this.dimensionalProblem(formula);
        if (problem) errors.push(this.error(rule, problem));
      }
      for (const entry of profile.action_characteristics ?? []) {
        const problem = this.dimensionalProblem(entry.value);
        if (problem) errors.push(this.error(rule, problem));
      }
    }
    for (const limit of [...(item.armor?.characteristic_limits ?? []), ...(item.shield?.characteristic_limits ?? [])]) {
      const problem = this.dimensionalProblem(limit.limit);
      if (problem) errors.push(this.error(rule, problem));
    }
  }

  private validateResource(rule: Rule, errors: { ruleCode: string; ruleName: string; message: string }[]): void {
    const spec = rule.spec as ResourceSpec | undefined;
    for (const adjustment of spec?.limit?.adjustments ?? []) {
      const problem = this.scalarProblem(adjustment.value, undefined);
      if (problem) errors.push(this.error(rule, problem));
    }
  }

  private validateStateDecay(rule: Rule, errors: { ruleCode: string; ruleName: string; message: string }[]): void {
    const state = rule.spec as StateSpec | undefined;
    for (const effect of state?.effects ?? []) {
      if (effect.type !== 'damage_over_time') continue;
      this.rejectIgnoredDecay(rule, effect.decay?.kind, errors);
    }
    for (const tick of state?.ticks ?? []) {
      if (tick.type === 'state_add' || tick.type === 'state_remove' || tick.type === 'state_value_step') {
        const problem = this.scalarProblem(tick.amount, undefined);
        if (problem) errors.push(this.error(rule, `${tick.type}: ${problem}`));
      }
      if (tick.type === 'parameter_check' && tick.difficulty) {
        const problem = this.scalarProblem(tick.difficulty, undefined);
        if (problem) errors.push(this.error(rule, `parameter_check: ${problem}`));
      }
      if (tick.type === 'damage_over_time') {
        this.rejectIgnoredDecay(rule, tick.decay?.kind, errors);
      }
    }
    for (const ticks of Object.values(state?.ticks_by_code ?? {})) {
      for (const tick of ticks) {
        if (tick.type === 'state_remove') {
          const problem = this.scalarProblem(tick.amount, undefined);
          if (problem) errors.push(this.error(rule, `state_remove: ${problem}`));
        }
      }
    }
    for (const effect of state?.effects ?? []) {
      if (effect.type !== 'state_modify') continue;
      if (effect.value) {
        const problem = this.scalarProblem(effect.value, undefined);
        if (problem) errors.push(this.error(rule, `state_modify: ${problem}`));
      }
      if (effect.target === 'decay') this.rejectIgnoredDecay(rule, effect.decay?.kind, errors);
    }
  }

  private validatePoisonDecay(rule: Rule, errors: { ruleCode: string; ruleName: string; message: string }[]): void {
    const poison = rule.spec as PoisonSpec | undefined;
    this.rejectIgnoredDecay(rule, poison?.default_decay?.kind, errors);
  }

  private rejectIgnoredDecay(
    rule: Rule,
    kind: string | undefined,
    errors: { ruleCode: string; ruleName: string; message: string }[],
  ): void {
    if (kind === 'characteristic' || kind === 'check') {
      errors.push(this.error(rule, 'затухание characteristic/check не вычисляется и недопустимо'));
    }
  }

  private scalarProblem(node: unknown, parameters: AbilityParameter[] | undefined): string | null {
    const type = this.nodeType(node);
    if (!type || !SCALAR_TYPES.has(type)) return 'скалярное поле содержит нескалярную формулу';
    if (type === 'parameter_floor_div') {
      const divisor = this.record(node).divisor;
      if (typeof divisor !== 'number' || !Number.isFinite(divisor) || divisor === 0) {
        return 'делитель parameter_floor_div должен быть ненулевым числом';
      }
    }
    if (type === 'characteristic_floor_div') {
      const divisor = this.record(node).divisor;
      if (typeof divisor !== 'number' || !Number.isFinite(divisor) || divisor <= 0) {
        return 'делитель characteristic_floor_div должен быть положительным числом';
      }
    }
    if (type === 'to_scalar') {
      const inner = this.record(node).value;
      if (this.nodeType(inner) === 'to_scalar') return 'повторный to_scalar внутри to_scalar';

      return this.dimensionalProblem(inner);
    }
    if (type === 'from_scalar') {
      return this.scalarProblem(this.record(node).value, parameters);
    }
    if (type === 'parameter' || type === 'parameter_floor_div') {
      return this.parameterProblem(node, 'scalar', parameters);
    }
    if (type === 'actionCharacteristic') {
      return this.multiplierProblem(node);
    }
    if (type === 'state_field' || type === 'target_field') {
      return this.fieldProblem(this.record(node).field);
    }
    if (type === 'state_total') {
      const code = this.record(node).state_code;
      if (typeof code !== 'string' || code === '') return 'state_total без кода состояния';
    }
    if (type === 'add' || type === 'subtract' || type === 'multiply' || type === 'min' || type === 'max') {
      const items = this.record(node).items;
      if (!Array.isArray(items) || items.length < (type === 'subtract' ? 2 : 1)) {
        return `${type}: нужен непустой список items`;
      }

      for (const item of items) {
        const problem = this.scalarProblem(item, parameters);
        if (problem) return problem;
      }
    }
    if (type === 'floor_div') {
      const divisor = this.record(node).divisor;
      const literal = this.record(divisor ?? {}).type === 'fixed' ? this.record(divisor).value : undefined;
      if (literal === 0) return 'floor_div: делитель не может быть нулём';

      return (
        this.scalarProblem(this.record(node).dividend, parameters) ??
        this.scalarProblem(this.record(node).divisor, parameters)
      );
    }
    if (type === 'clamp') {
      const min = this.record(node).min;
      const max = this.record(node).max;
      const literalMin = this.record(min ?? {}).type === 'fixed' ? this.record(min).value : undefined;
      const literalMax = this.record(max ?? {}).type === 'fixed' ? this.record(max).value : undefined;
      if (typeof literalMin === 'number' && typeof literalMax === 'number' && literalMin > literalMax) {
        return 'clamp: нижняя граница больше верхней';
      }

      return (
        this.scalarProblem(this.record(node).value, parameters) ??
        (min === undefined ? null : this.scalarProblem(min, parameters)) ??
        (max === undefined ? null : this.scalarProblem(max, parameters))
      );
    }
    if (type === 'if') {
      return (
        this.conditionProblem(this.record(node).condition, parameters) ??
        this.scalarProblem(this.record(node).then, parameters) ??
        this.scalarProblem(this.record(node).else, parameters)
      );
    }

    return null;
  }

  private conditionProblem(node: unknown, parameters: AbilityParameter[] | undefined): string | null {
    const type = this.nodeType(node);
    if (type === 'gte') {
      return (
        this.scalarProblem(this.record(node).left, parameters) ??
        this.scalarProblem(this.record(node).right, parameters)
      );
    }
    if (type === 'is_set' || type === 'is_true') {
      const problem = this.fieldProblem(this.record(node).field);

      return problem ? `${type}: ${problem}` : null;
    }
    if (type === 'state_present') {
      const code = this.record(node).state_code;

      return typeof code === 'string' && code !== '' ? null : 'state_present без кода состояния';
    }

    return 'условие if неизвестно';
  }

  private fieldProblem(field: unknown): string | null {
    if (field === 'value') return null;
    if (typeof field === 'string' && field.startsWith('parameters.') && field.length > 'parameters.'.length)
      return null;

    return 'поле должно быть value или parameters.<code>';
  }

  private dimensionalProblem(node: unknown): string | null {
    const type = this.nodeType(node);
    if (!type || !DIMENSIONAL_TYPES.has(type)) return 'размерное поле содержит неразмерную формулу';
    if (type === 'parameter') return 'размерный параметр в формуле недопустим';
    if (type === 'max' || type === 'min') {
      const items = this.record(node).items;
      if (!Array.isArray(items) || items.length === 0) return `${type}: нужен непустой список items`;

      for (const item of items) {
        const problem = this.dimensionalProblem(item);
        if (problem) return problem;
      }

      return null;
    }

    return type === 'actionCharacteristic' ? this.multiplierProblem(node) : null;
  }

  private parameterProblem(
    node: unknown,
    expected: 'scalar' | 'dimensional',
    parameters: AbilityParameter[] | undefined,
  ): string | null {
    const code = this.record(node).parameter_code;
    if (typeof code !== 'string' || code === '') return 'формула параметра без кода';
    const declared = parameters?.find((parameter) => parameter.code === code);
    if (!declared) return `формула ссылается на необъявленный параметр «${code}»`;
    if (declared.kind !== expected) {
      return `параметр «${code}» объявлен как ${declared.kind}, а поле ждёт ${expected}`;
    }

    return null;
  }

  private multiplierProblem(node: unknown): string | null {
    const multiplier = this.record(node).multiplier;
    if (multiplier === undefined) return null;
    if (typeof multiplier !== 'number' || !Number.isFinite(multiplier)) {
      return 'multiplier силы действия должен быть конечным числом';
    }

    return null;
  }

  private nodeType(node: unknown): string | null {
    if (!node || typeof node !== 'object' || !('type' in node)) return null;
    const type = (node as { type?: unknown }).type;

    return typeof type === 'string' ? type : null;
  }

  private record(node: unknown): Record<string, unknown> {
    return node as Record<string, unknown>;
  }

  private error(rule: Rule, message: string): { ruleCode: string; ruleName: string; message: string } {
    return { ruleCode: rule.code, ruleName: rule.name, message };
  }
}
