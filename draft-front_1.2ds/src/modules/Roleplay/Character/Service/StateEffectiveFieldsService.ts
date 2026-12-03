import type { FormulaContext, StateRowView } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { StateFieldChain } from '@/modules/Roleplay/Character/Dto/State/StateFieldChain';
import type { StateFieldCodeGroup } from '@/modules/Roleplay/Character/Dto/State/StateFieldCodeGroup';
import type { StateFieldEntry } from '@/modules/Roleplay/Character/Dto/State/StateFieldEntry';
import type { StateFieldOperation } from '@/modules/Roleplay/Character/Dto/State/StateFieldOperation';
import type { StateFieldPlan } from '@/modules/Roleplay/Character/Dto/State/StateFieldPlan';
import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateFieldRowsGroup } from '@/modules/Roleplay/Character/Dto/State/StateFieldRowsGroup';
import type { StateFieldSource } from '@/modules/Roleplay/Character/Dto/State/StateFieldSource';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { StateFieldsInput } from '@/modules/Roleplay/Character/Dto/State/StateFieldsInput';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { StateModifierSource } from '@/modules/Roleplay/Character/Dto/StateModifierSource';
import type { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import type { StateFieldModifiersService } from '@/modules/Roleplay/Character/Service/StateFieldModifiersService';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StateModify, StateModifyTarget } from '@/modules/Roleplay/Rule/Dto/State/StateModify';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { DamageOverTimeTick } from '@/modules/Roleplay/Rule/Dto/State/DamageOverTimeTick';
import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { AbilitySpec } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { activeStateEffects } from '@/modules/Roleplay/Character/Utils/State/activeStateEffects';

/** Модификаторы по цели и полю. */
type ModifierGroups = Map<string, Map<StateModifyTarget, StateFieldSource[]>>;
/** Значение строки: число или размерное. */
type FieldValue = number | DimensionalNumberValue;

/**
 * Эффективная проекция состояний: слияние `sum`/`max`, параметры экземпляра,
 * подавление, упадок и `state_modify` (эффекты и гранты).
 *
 * PHP считает ту же проекцию; формулы модификаторов фиксируются планом первого
 * прохода, поэтому тиковая рабочая копия не зависит от собственного результата.
 */
export class StateEffectiveFieldsService {
  constructor(
    private readonly formula: FormulaEvaluationService,
    private readonly modifiers: StateFieldModifiersService,
  ) {}

  /** Проекция листа без плана. */
  build(input: StateFieldsInput): StateFields {
    return this.capture(input).fields;
  }

  /** Проекция и зафиксированный план `state_modify`. */
  capture(input: StateFieldsInput): { fields: StateFields; plan: StateFieldPlan } {
    const codes = this.codes(input);
    const ranks = this.declineRanks(input.rules);
    const suppressed = this.suppressed(codes, ranks);
    const sources = this.modifierSources(codes, suppressed, this.grants(input));
    const withTargets = this.withTargets(input, codes, sources);
    const rows = this.rows(withTargets, suppressed);
    const plan = this.compile(withTargets, rows, this.groupModifiers(sources, withTargets), input.context);
    this.applyPlan(rows, plan);

    return { fields: this.document(rows), plan };
  }

  /** Повторная проекция по зафиксированному плану: формулы не пересчитываются. */
  reapply(input: StateFieldsInput, plan: StateFieldPlan): StateFields {
    const codes = this.codes(input);
    const suppressed = this.suppressed(codes, this.declineRanks(input.rules));
    for (const [code, spec] of plan.specs) {
      if (!codes[code]) codes[code] = { spec, rows: [] };
    }
    const rows = this.rows(codes, suppressed);
    this.applyPlan(rows, plan);

    return this.document(rows);
  }

  /** Эффективные строки кода без производных и подавленных. */
  rowsOf(fields: StateFields, code: string): StateFieldRow[] {
    return (fields[code]?.rows ?? []).filter((row) => row.derived !== true && row.suppressed !== true);
  }

  /** Итоги number-состояний. */
  totals(fields: StateFields): Map<string, number> {
    const totals = new Map<string, number>();
    for (const [code, entry] of Object.entries(fields)) {
      if (typeof entry.total === 'number') totals.set(code, entry.total);
    }

    return totals;
  }

  private specsOf(rules: Rule[]): Map<string, StateSpec> {
    const specs = new Map<string, StateSpec>();
    for (const rule of rules) {
      if (rule.type !== 'state') continue;
      const spec = rule.spec as StateSpec | undefined;
      if (spec && spec.value_type) specs.set(rule.code, spec);
    }

    return specs;
  }

  private codes(input: StateFieldsInput): Record<string, StateFieldCodeGroup> {
    const specs = this.specsOf(input.rules);
    const codes: Record<string, StateFieldCodeGroup> = {};
    for (const row of input.version.states) {
      const spec = specs.get(row.stateRuleCode);
      if (!spec) continue;
      const group = codes[row.stateRuleCode] ?? { spec, rows: [] };
      group.rows.push(this.toRow(row));
      codes[row.stateRuleCode] = group;
    }

    return codes;
  }

  private toRow(row: CharacterStateValue): StateFieldRow {
    const result: StateFieldRow = {
      stateRuleCode: row.stateRuleCode,
      parameters: { ...(row.parameters ?? {}) },
    };
    if (row.id !== undefined) result.id = row.id;
    if (row.runtime === true) result.runtime = true;
    if (row.runtimeId !== undefined) result.runtimeId = row.runtimeId;
    if (row.sourceRuleCode !== undefined) result.sourceRuleCode = row.sourceRuleCode;
    if (row.boundSourceKey !== undefined) result.boundSourceKey = row.boundSourceKey;
    if (row.boundSustainId !== undefined) result.boundSustainId = row.boundSustainId;
    if (row.maim !== undefined) result.maim = row.maim;
    if (row.value !== undefined) result.value = row.value;
    if (row.dimensionalValue !== undefined) result.value = row.dimensionalValue;

    return result;
  }

  /** Ранги упадка из ролей исходов проверок. */
  private declineRanks(rules: Rule[]): Map<string, number> {
    const ranks = new Map<string, number>();
    for (const rule of rules) {
      if (rule.type !== 'check') continue;
      const spec = rule.spec as { outcomes?: { state_rule_code?: string | null; role?: string | null }[] };
      for (const outcome of spec.outcomes ?? []) {
        if (!outcome.role || !outcome.state_rule_code) continue;
        const rank = outcome.role === 'weakness' ? 1 : outcome.role === 'disabled' ? 2 : 3;
        ranks.set(outcome.state_rule_code, rank);
      }
    }

    return ranks;
  }

  /** Подавленные коды: чужие `suppressed_state_codes` и младшие ранги упадка. */
  private suppressed(codes: Record<string, StateFieldCodeGroup>, ranks: Map<string, number>): Set<string> {
    const suppressed = new Set<string>();
    let changed = true;
    while (changed) {
      changed = false;
      for (const [code, group] of Object.entries(codes)) {
        if (suppressed.has(code)) continue;
        for (const target of group.spec.suppressed_state_codes ?? []) {
          if (suppressed.has(target)) continue;
          suppressed.add(target);
          changed = true;
        }
      }
    }

    let top = 0;
    for (const code of Object.keys(codes)) {
      if (suppressed.has(code)) continue;
      top = Math.max(top, ranks.get(code) ?? 0);
    }
    for (const code of Object.keys(codes)) {
      const rank = ranks.get(code);
      if (rank !== undefined && rank < top) suppressed.add(code);
    }

    return suppressed;
  }

  /** Источники `state_modify` в детерминированном порядке. */
  private modifierSources(
    codes: Record<string, StateFieldCodeGroup>,
    suppressed: Set<string>,
    grants: StateModifierSource[],
  ): StateFieldSource[] {
    const sources: StateFieldSource[] = [];
    for (const code of Object.keys(codes).sort()) {
      const group = codes[code];
      if (!group || suppressed.has(code)) continue;
      for (const row of this.effectiveRowsOf(group)) {
        const units = typeof row.value === 'number' ? row.value : 1;
        for (const effect of activeStateEffects(group.spec, row.parameters ?? {})) {
          if (effect.type !== 'state_modify') continue;
          if (effect.per_unit === true && units === 0) continue;
          sources.push({ modify: effect, row, units, parameters: {} });
        }
      }
    }
    for (const grant of grants) {
      sources.push({ modify: grant.modify, row: null, units: grant.units, parameters: grant.parameters });
    }

    return sources;
  }

  /** Гранты выбранных и автоматических расовых способностей. */
  private grants(input: StateFieldsInput): StateModifierSource[] {
    const sources: StateModifierSource[] = [];
    for (const ability of input.version.abilities ?? []) {
      if (ability.level < 1) continue;
      const spec = this.abilitySpecOf(input.rules, ability.ruleCode);
      if (!spec) continue;
      for (const block of spec.grants ?? []) {
        if (block.level > ability.level) continue;
        for (const grant of block.grants) {
          if (grant.type !== 'state_modify') continue;
          if (grant.permanent === false && block.level !== ability.level) continue;
          const modify = this.grantModify(grant);
          if (!modify) continue;
          sources.push({
            modify,
            sourceCode: ability.ruleCode,
            units: Math.max(1, block.level),
            parameters: this.numericParameters(ability.parameters),
          });
        }
      }
    }

    return sources.sort((left, right) =>
      left.sourceCode === right.sourceCode ? left.units - right.units : left.sourceCode.localeCompare(right.sourceCode),
    );
  }

  private abilitySpecOf(rules: Rule[], code: string): AbilitySpecBase | null {
    const rule = rules.find((candidate) => candidate.code === code && candidate.type === 'ability');
    if (!rule) return null;
    const spec = rule.spec as AbilitySpec | undefined;
    if (!spec || spec.type === 'group') return null;

    return spec;
  }

  private grantModify(grant: Extract<Grant, { type: 'state_modify' }>): StateModify | null {
    const modify: StateModify = {
      target_state_code: grant.target_state_code,
      target: grant.target,
      operation: grant.operation,
    };
    if (grant.value) modify.value = grant.value;
    if (grant.per_unit === true) modify.per_unit = true;
    if (grant.source_code !== undefined) modify.source_code = grant.source_code;
    if (grant.decay !== undefined) modify.decay = grant.decay;

    return modify;
  }

  private numericParameters(parameters: Record<string, unknown> | undefined): Record<string, number> {
    const result: Record<string, number> = {};
    for (const [code, value] of Object.entries(parameters ?? {})) {
      if (typeof value === 'number') result[code] = value;
    }

    return result;
  }

  /** Цели модификаторов без реальных строк (derived-значение). */
  private withTargets(
    input: StateFieldsInput,
    codes: Record<string, StateFieldCodeGroup>,
    sources: StateFieldSource[],
  ): Record<string, StateFieldCodeGroup> {
    const specs = this.specsOf(input.rules);
    for (const source of sources) {
      const target = source.modify.target_state_code;
      if (codes[target]) continue;
      const spec = specs.get(target);
      if (spec) codes[target] = { spec, rows: [] };
    }
    for (const rule of input.rules) {
      if (rule.type !== 'state') continue;
      const spec = rule.spec as StateSpec | undefined;
      if (!spec) continue;
      for (const tick of spec.ticks ?? []) {
        if (tick.type !== 'state_raise') continue;
        if (codes[tick.target_state_code]) continue;
        const target = specs.get(tick.target_state_code);
        if (target) codes[tick.target_state_code] = { spec: target, rows: [] };
      }
    }

    return codes;
  }

  /** Эффективные строки по коду. */
  private rows(
    codes: Record<string, StateFieldCodeGroup>,
    suppressed: Set<string>,
  ): Record<string, StateFieldRowsGroup> {
    const result: Record<string, StateFieldRowsGroup> = {};
    for (const code of Object.keys(codes).sort()) {
      const group = codes[code];
      if (!group) continue;
      const isSuppressed = suppressed.has(code);
      const rows = this.effectiveRowsOf(group);
      if (isSuppressed) {
        for (const row of rows) row.suppressed = true;
      }
      result[code] = { spec: group.spec, total: isSuppressed ? 0 : this.total(rows, group.spec), rows };
    }

    return result;
  }

  /** Слияние `sum`/`max` или строки `independent`. */
  private effectiveRowsOf(group: StateFieldCodeGroup): StateFieldRow[] {
    const sorted = [...group.rows].sort((left, right) => this.rowOrder(left) - this.rowOrder(right));
    if (sorted.length === 0) return [];
    if (group.spec.aggregation === 'independent') {
      return sorted.map((row) => this.separate(row, group.spec));
    }

    return [this.merge(sorted, group.spec)];
  }

  private rowOrder(row: StateFieldRow): number {
    if (typeof row.id === 'number') return row.id;
    if (typeof row.runtimeId === 'string') return Number.MAX_SAFE_INTEGER / 2;

    return Number.MAX_SAFE_INTEGER;
  }

  private merge(rows: StateFieldRow[], spec: StateSpec): StateFieldRow {
    const first = rows[0];
    if (!first) throw new Error('stateFields: пустая группа строк');
    const merged: StateFieldRow = {
      ...this.identity(first),
      parameters: { ...first.parameters },
    };
    let value: FieldValue = this.value(first, spec);
    for (const next of rows.slice(1)) {
      merged.parameters = { ...merged.parameters, ...next.parameters };
      value = this.mergedValue(value, this.value(next, spec), spec);
    }
    merged.value = this.clamp(value, spec);

    return merged;
  }

  private separate(row: StateFieldRow, spec: StateSpec): StateFieldRow {
    return { ...this.identity(row), parameters: { ...row.parameters }, value: this.clamp(this.value(row, spec), spec) };
  }

  private identity(row: StateFieldRow): StateFieldRow {
    const result: StateFieldRow = { stateRuleCode: row.stateRuleCode, parameters: {} };
    if (row.id !== undefined) result.id = row.id;
    if (row.runtime === true) result.runtime = true;
    if (row.runtimeId !== undefined) result.runtimeId = row.runtimeId;
    if (row.sourceRuleCode !== undefined) result.sourceRuleCode = row.sourceRuleCode;
    if (row.boundSourceKey !== undefined) result.boundSourceKey = row.boundSourceKey;
    if (row.boundSustainId !== undefined) result.boundSustainId = row.boundSustainId;
    if (row.maim !== undefined) result.maim = row.maim;

    return result;
  }

  private value(row: StateFieldRow, spec: StateSpec): FieldValue {
    if (spec.value_type === 'flag') return 1;
    const value = row.value;
    if (spec.value_type === 'number') {
      if (typeof value !== 'number') throw new Error('stateFields: значение number-состояния не число');

      return value;
    }
    if (value !== null && typeof value === 'object') return { base: value.base, size: value.size };

    throw new Error('stateFields: значение dimensional-состояния не пара');
  }

  private mergedValue(current: FieldValue, incoming: FieldValue, spec: StateSpec): FieldValue {
    if (spec.aggregation === 'set') return incoming;
    if (typeof current === 'number' && typeof incoming === 'number') {
      return spec.aggregation === 'max' ? Math.max(current, incoming) : current + incoming;
    }
    if (typeof current === 'number' || typeof incoming === 'number') return incoming;
    if (current.size !== incoming.size) return incoming;
    if (spec.aggregation === 'max') return incoming.base > current.base ? incoming : current;

    return { base: current.base + incoming.base, size: current.size };
  }

  private clamp(value: FieldValue | undefined, spec: StateSpec): FieldValue | undefined {
    if (typeof value !== 'number') return value;
    let result = value;
    if (typeof spec.value_min === 'number') result = Math.max(result, spec.value_min);
    if (typeof spec.value_max === 'number') result = Math.min(result, spec.value_max);

    return result;
  }

  private total(rows: StateFieldRow[], spec: StateSpec): number | null {
    if (spec.value_type !== 'number') return null;
    let total = 0;
    for (const row of rows) {
      if (typeof row.value !== 'number') continue;
      if (spec.aggregation === 'set') total = row.value;
      else total = spec.aggregation === 'max' ? Math.max(total, row.value) : total + row.value;
    }

    return total;
  }

  private groupModifiers(sources: StateFieldSource[], codes: Record<string, StateFieldCodeGroup>): ModifierGroups {
    const plan: ModifierGroups = new Map();
    for (const source of sources) {
      const target = source.modify.target_state_code;
      if (!codes[target]) continue;
      const fields = plan.get(target) ?? new Map<StateModifyTarget, StateFieldSource[]>();
      const list = fields.get(source.modify.target) ?? [];
      list.push(source);
      fields.set(source.modify.target, list);
      plan.set(target, fields);
    }

    return plan;
  }

  private compile(
    codes: Record<string, StateFieldCodeGroup>,
    rows: Record<string, StateFieldRowsGroup>,
    groups: ModifierGroups,
    context: FormulaContext,
  ): StateFieldPlan {
    const operations = new Map<string, Map<StateModifyTarget, StateFieldChain>>();
    for (const field of ['value', 'period', 'damage', 'decay'] as StateModifyTarget[]) {
      for (const [code, fields] of groups) {
        const target = rows[code];
        const sources = fields.get(field);
        if (!target || !sources || sources.length === 0) continue;
        const chain = this.compileField(code, field, sources, target, context, rows);
        const holder = operations.get(code) ?? new Map<StateModifyTarget, StateFieldChain>();
        holder.set(field, chain);
        operations.set(code, holder);
      }
    }

    const damageChains = new Map<string, StateFieldOperation[]>();
    for (const group of Object.values(codes)) {
      for (const tick of group.spec.ticks ?? []) {
        if (tick.type !== 'state_add') continue;
        const target = rows[tick.target_state_code];
        if (!target) continue;
        const sources = groups.get(tick.target_state_code)?.get('damage');
        if (!sources || sources.length === 0) continue;
        const chain = this.operations(sources, tick.target_state_code, 'damage', target, context, rows, null);
        if (chain.length > 0) damageChains.set(tick.target_state_code, chain);
      }
    }

    const specs = new Map<string, StateSpec>();
    for (const [code, group] of Object.entries(codes)) specs.set(code, group.spec);

    return { specs, operations, damageChains };
  }

  private compileField(
    code: string,
    field: StateModifyTarget,
    sources: StateFieldSource[],
    target: StateFieldRowsGroup,
    context: FormulaContext,
    totals: Record<string, StateFieldRowsGroup>,
  ): StateFieldChain {
    const fallback = this.operations(sources, code, field, target, context, totals, null);
    if (target.spec.aggregation !== 'independent') return { default: fallback, rows: {} };
    const rows: Record<string, StateFieldOperation[]> = {};
    for (const row of target.rows) {
      rows[this.rowKey(row)] = this.operations(sources, code, field, target, context, totals, row);
    }
    const keys = Object.keys(rows);
    const first = keys.length > 0 ? rows[keys[0] as string] : undefined;

    return { default: first ?? fallback, rows };
  }

  private operations(
    sources: StateFieldSource[],
    code: string,
    field: StateModifyTarget,
    target: StateFieldRowsGroup,
    context: FormulaContext,
    totals: Record<string, StateFieldRowsGroup>,
    targetRow: StateFieldRow | null,
  ): StateFieldOperation[] {
    const targetView = this.targetRow(code, target, targetRow);
    const operations: StateFieldOperation[] = [];
    for (const source of sources) {
      const modify = source.modify;
      if (modify.target !== field) continue;
      if (field === 'decay' && modify.decay) {
        operations.push({ operation: 'set', value: 0, decay: modify.decay });
        continue;
      }
      operations.push({
        operation: modify.operation,
        value: this.operationValue(source, context, totals, targetView),
      });
    }

    return operations;
  }

  private targetRow(code: string, target: StateFieldRowsGroup, targetRow: StateFieldRow | null): StateRowView {
    const row = targetRow ?? target.rows[0] ?? null;
    const value =
      target.spec.aggregation !== 'independent' ? (target.total ?? 0) : typeof row?.value === 'number' ? row.value : 0;

    return { code, value, parameters: row?.parameters ?? {} };
  }

  private operationValue(
    source: StateFieldSource,
    context: FormulaContext,
    totals: Record<string, StateFieldRowsGroup>,
    targetView: StateRowView,
  ): number {
    const formula = source.modify.value;
    if (!formula) throw new Error('state_modify: операция без формулы');
    const snapshot = this.snapshot(totals);
    const extended: FormulaContext = {
      ...context,
      stateRows: snapshot.rows,
      stateTotals: snapshot.totals,
      targetState: targetView,
      stateRow: source.row ? this.viewOf(source.row) : null,
    };
    const withParameters: FormulaContext =
      Object.keys(source.parameters).length === 0
        ? extended
        : { ...extended, parameterValues: (code: string) => source.parameters[code] };
    const value = this.formula.evaluateScalar(formula, withParameters);

    return source.modify.per_unit === true ? value * source.units : value;
  }

  private snapshot(totals: Record<string, StateFieldRowsGroup>): {
    rows: Map<string, StateRowView[]>;
    totals: Map<string, number>;
  } {
    const rows = new Map<string, StateRowView[]>();
    const totalMap = new Map<string, number>();
    for (const [code, entry] of Object.entries(totals)) {
      rows.set(
        code,
        entry.rows.map((row) => this.viewOf(row)),
      );
      if (typeof entry.total === 'number') totalMap.set(code, entry.total);
    }

    return { rows, totals: totalMap };
  }

  private viewOf(row: StateFieldRow): StateRowView {
    const view: StateRowView = { code: row.stateRuleCode, parameters: row.parameters };
    if (typeof row.value === 'number') view.value = row.value;
    if (row.value !== null && typeof row.value === 'object') view.dimensionalValue = row.value;
    if (row.derived === true) view.derived = true;

    return view;
  }

  private applyPlan(rows: Record<string, StateFieldRowsGroup>, plan: StateFieldPlan): void {
    this.applyValue(rows, plan);
    this.applyRaises(rows);
    this.applyTicks(rows, plan);
    this.applyDamageChains(rows, plan);
  }

  /** Вклады `state_raise`: производные строки цели с меткой источника. */
  private applyRaises(rows: Record<string, StateFieldRowsGroup>): void {
    const contributions = new Map<string, StateFieldRow[]>();
    for (const [code, entry] of Object.entries(rows)) {
      if (typeof entry.total !== 'number') continue;
      for (const tick of entry.spec.ticks ?? []) {
        if (tick.type !== 'state_raise' || tick.every <= 0) continue;
        if (!rows[tick.target_state_code]) continue;
        const value = Math.max(0, Math.trunc(Math.max(0, entry.total - (tick.offset ?? 0)) / tick.every));
        if (value <= 0) continue;
        const list = contributions.get(tick.target_state_code) ?? [];
        list.push({
          stateRuleCode: tick.target_state_code,
          derived: true,
          parameters: {},
          sourceRuleCode: code,
          value,
        });
        contributions.set(tick.target_state_code, list);
      }
    }
    for (const [target, rowsToAdd] of contributions) {
      const entry = rows[target];
      if (!entry || entry.rows[0]?.suppressed === true) continue;
      entry.rows.push(...rowsToAdd);
      entry.total = this.total(entry.rows, entry.spec);
    }
  }

  private applyValue(rows: Record<string, StateFieldRowsGroup>, plan: StateFieldPlan): void {
    for (const [code, entry] of Object.entries(rows)) {
      if (entry.spec.value_type !== 'number') continue;
      for (const row of entry.rows) {
        const operations = this.chainOf(plan, code, 'value', this.rowKey(row));
        if (operations.length === 0 || typeof row.value !== 'number') continue;
        row.value = this.modifiers.apply(
          operations,
          row.value,
          entry.spec.value_min ?? null,
          entry.spec.value_max ?? null,
        );
      }
      if (entry.rows.length === 0 && entry.spec.aggregation !== 'independent') {
        const operations = this.chainOf(plan, code, 'value', '*');
        if (operations.length > 0) {
          entry.rows.push({
            stateRuleCode: code,
            derived: true,
            parameters: {},
            value: this.modifiers.apply(operations, 0, entry.spec.value_min ?? null, entry.spec.value_max ?? null),
          });
        }
      }
      if (entry.rows[0]?.suppressed !== true) entry.total = this.total(entry.rows, entry.spec);
    }
  }

  private applyTicks(rows: Record<string, StateFieldRowsGroup>, plan: StateFieldPlan): void {
    for (const [code, entry] of Object.entries(rows)) {
      const tick = this.dotTick(entry.spec);
      if (!tick) continue;
      for (const row of entry.rows) {
        const key = this.rowKey(row);
        row.period = this.modifiers.apply(this.chainOf(plan, code, 'period', key), this.period(row, tick), 1, null);
        this.applyDecay(row, tick, this.chainOf(plan, code, 'decay', key));
        this.applyDamage(row, tick, this.chainOf(plan, code, 'damage', key));
      }
    }
  }

  private applyDamageChains(rows: Record<string, StateFieldRowsGroup>, plan: StateFieldPlan): void {
    for (const entry of Object.values(rows)) {
      for (const tick of entry.spec.ticks ?? []) {
        if (tick.type !== 'state_add') continue;
        const target = rows[tick.target_state_code];
        const operations = plan.damageChains.get(tick.target_state_code) ?? [];
        if (!target || operations.length === 0) continue;
        for (const row of target.rows) row.damageModifiers = operations;
      }
    }
  }

  private chainOf(plan: StateFieldPlan, code: string, field: StateModifyTarget, key: string): StateFieldOperation[] {
    const chain = plan.operations.get(code)?.get(field);
    if (!chain) return [];

    return chain.rows[key] ?? chain.default;
  }

  private rowKey(row: StateFieldRow): string {
    if (typeof row.id === 'number') return `id:${row.id}`;
    if (typeof row.runtimeId === 'string' && row.runtimeId !== '') return `runtime:${row.runtimeId}`;

    return '*';
  }

  private period(row: StateFieldRow, tick: DamageOverTimeTick): number {
    const periodicity = row.parameters.periodicity;
    if (periodicity && typeof periodicity === 'object') {
      const value = (periodicity as { value?: unknown }).value;
      if (typeof value === 'number' && value >= 1) return Math.floor(value);
    }
    if (tick.periodicity && typeof tick.periodicity.value === 'number') {
      return Math.max(1, Math.floor(tick.periodicity.value));
    }

    return 1;
  }

  private applyDecay(row: StateFieldRow, tick: DamageOverTimeTick, operations: StateFieldOperation[]): void {
    const replaced = this.decaySet(operations);
    if (replaced) {
      row.decay = replaced;

      return;
    }
    const decay = this.decayShape(row, tick);
    if (!decay) {
      row.decay = { kind: 'fixed', value: 0 };

      return;
    }
    if (decay.kind === 'fixed') {
      row.decay = { kind: 'fixed', value: this.modifiers.apply(operations, decay.value, 0, null) };
    } else if (decay.kind === 'dimensional') {
      row.decay = {
        kind: 'dimensional',
        base: this.modifiers.apply(operations, decay.base, 0, null),
        size: decay.size,
      };
    } else {
      row.decay = decay;
    }
  }

  private decaySet(operations: StateFieldOperation[]): StateDecay | null {
    let node: StateDecay | null = null;
    for (const operation of operations) {
      if (operation.operation === 'set' && operation.decay) node = operation.decay;
    }

    return node;
  }

  private decayShape(row: StateFieldRow, tick: DamageOverTimeTick): StateDecay | null {
    const fromParameters = row.parameters.decay;
    if (fromParameters && typeof fromParameters === 'object' && 'kind' in fromParameters) {
      return fromParameters as StateDecay;
    }

    return tick.decay ?? null;
  }

  private applyDamage(row: StateFieldRow, tick: DamageOverTimeTick, operations: StateFieldOperation[]): void {
    const base = this.damageBase(row, tick);
    if (base === null) return;
    if (typeof base === 'number') {
      row.damage = this.modifiers.apply(operations, base, 0, null);
    } else {
      row.damage = { base: this.modifiers.apply(operations, base.base, 0, null), size: base.size };
    }
  }

  private damageBase(row: StateFieldRow, tick: DamageOverTimeTick): FieldValue | null {
    if (tick.damage.kind === 'fixed') return tick.damage.amount;
    if (tick.damage.kind === 'value') return this.numeric(row.value);

    return this.numeric(row.parameters[tick.damage.parameter]);
  }

  private numeric(value: unknown): FieldValue | null {
    if (typeof value === 'number') return value;
    if (value && typeof value === 'object') {
      const pair = value as { base?: unknown; size?: unknown };
      if (typeof pair.base === 'number' && typeof pair.size === 'number') {
        return { base: pair.base, size: pair.size };
      }
    }

    return null;
  }

  private dotTick(spec: StateSpec): DamageOverTimeTick | null {
    for (const tick of spec.ticks ?? []) {
      if (tick.type === 'damage_over_time') return tick;
    }

    return null;
  }

  private document(rows: Record<string, StateFieldRowsGroup>): StateFields {
    const fields: StateFields = {};
    for (const [code, entry] of Object.entries(rows)) {
      const outputRows: StateFieldRow[] = [];
      for (const row of entry.rows) {
        const out: StateFieldRow = { ...this.identity(row), parameters: { ...row.parameters } };
        if (row.derived === true) out.derived = true;
        if (row.value !== undefined) out.value = row.value;
        if (row.period !== undefined) out.period = row.period;
        if (row.damage !== undefined) out.damage = row.damage;
        if (row.damageModifiers !== undefined) out.damageModifiers = row.damageModifiers;
        if (row.decay !== undefined) out.decay = row.decay;
        if ('duration' in row.parameters) out.duration = row.parameters.duration as number | null;
        if (row.suppressed === true) out.suppressed = true;
        outputRows.push(out);
      }
      const documentEntry: StateFieldEntry = { rows: outputRows };
      if (typeof entry.total === 'number') documentEntry.total = entry.total;
      fields[code] = documentEntry;
    }

    return fields;
  }
}
