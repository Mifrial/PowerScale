import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext, StateRowView } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { StateFieldsInput } from '@/modules/Roleplay/Character/Dto/State/StateFieldsInput';
import type { IStateTickFormula } from '@/modules/Roleplay/Game/Interface/IStateTickFormula';
import type { IStateTickFields } from '@/modules/Roleplay/Game/Interface/IStateTickFields';
import type { StateMutation } from '@/modules/Roleplay/Game/Dto/StateMutation';
import type { StateTickDamage } from '@/modules/Roleplay/Game/Dto/StateTickDamage';
import type { StateTickIncrease } from '@/modules/Roleplay/Game/Dto/StateTickIncrease';
import type { StateTickInput } from '@/modules/Roleplay/Game/Dto/StateTickInput';
import type { StateTickResult } from '@/modules/Roleplay/Game/Dto/StateTickResult';
import type { StateTickRoll } from '@/modules/Roleplay/Game/Dto/StateTickRoll';
import type { StateTickWorkingCopy } from '@/modules/Roleplay/Game/Dto/StateTickWorkingCopy';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { DamageOverTimeTick } from '@/modules/Roleplay/Rule/Dto/State/DamageOverTimeTick';
import type { StateAddTick } from '@/modules/Roleplay/Rule/Dto/State/StateAddTick';
import type { StateCheckTick } from '@/modules/Roleplay/Rule/Dto/State/StateCheckTick';
import type { StateParameterCheckTick } from '@/modules/Roleplay/Rule/Dto/State/StateParameterCheckTick';
import type { StateRaiseTick } from '@/modules/Roleplay/Rule/Dto/State/StateRaiseTick';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateValueStepTick } from '@/modules/Roleplay/Rule/Dto/State/StateValueStepTick';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { MaimThresholds } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import type { InjuryOutcome } from '@/modules/Roleplay/Game/Dto/InjuryOutcome';
import type { IStateTickGraph } from '@/modules/Roleplay/Game/Interface/IStateTickGraph';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';

/**
 * Тиковый проход состояний: `state_add`, `state_raise`, `state_value_step`,
 * `parameter_check`, `state_check`, затем `damage_over_time`.
 *
 * Работает по рабочей копии листа и пересобирает проекцию по зафиксированному
 * плану `state_modify` после каждой операции; периодический урон отдаётся
 * вызывающему, чтобы тот провёл его через боевой конвейер.
 */
export class StateTickMathService {
  constructor(
    private readonly fields: IStateTickFields,
    private readonly formula: IStateTickFormula,
    private readonly graph: IStateTickGraph,
  ) {}

  plan(input: StateTickInput): StateTickResult {
    const specs = this.specsOf(input.rules);
    const captured = this.fields.capture(this.inputOf(input, input.version));
    const working: StateTickWorkingCopy = {
      version: this.copy(input.version),
      fields: captured.fields,
      plan: captured.plan,
    };
    const order = this.graph.order(specs);
    const startTotals = this.fields.totals(working.fields);
    const operations: StateMutation[] = [];
    const rolls: StateTickRoll[] = [];
    const increase: StateTickIncrease[] = [];
    const damage: StateTickDamage[] = [];

    for (const code of order) {
      const spec = specs[code];
      if (!spec || this.fields.rowsOf(working.fields, code).length === 0) continue;
      for (const tick of spec.ticks ?? []) {
        if (tick.type === 'state_add') this.stateAdd(input, working, code, tick, operations, increase);
        if (tick.type === 'state_raise') this.stateRaise(input, working, code, tick, startTotals, increase);
        if (tick.type === 'state_value_step') this.valueStep(input, working, code, tick, operations);
        if (tick.type === 'parameter_check') this.parameterCheck(input, working, code, tick, rolls, operations);
        if (tick.type === 'state_check') {
          this.stateCheck(input, working, code, tick, startTotals, rolls, operations);
        }
      }
    }

    for (const code of order) {
      const spec = specs[code];
      const tick = spec ? this.dotTick(spec) : null;
      if (!spec || !tick) continue;
      for (const row of this.fields.rowsOf(working.fields, code)) {
        const event = this.dotRow(input, working, row, tick, operations);
        if (!event) continue;
        damage.push(event);
        if (input.applyDamage) {
          working.version = this.refresh(input, working, input.applyDamage(event, working.version));
        }
      }
    }

    return { version: working.version, operations, rolls, increase, damage };
  }

  private inputOf(input: StateTickInput, version: CharacterVersion): StateFieldsInput {
    return { rules: input.rules, version, context: input.context };
  }

  private refresh(input: StateTickInput, working: StateTickWorkingCopy, version: CharacterVersion): CharacterVersion {
    working.version = version;
    working.fields = this.fields.reapply(this.inputOf(input, working.version), working.plan);

    return version;
  }

  private copy(version: CharacterVersion): CharacterVersion {
    return {
      ...version,
      states: version.states.map((state) => ({
        ...state,
        ...(state.parameters ? { parameters: { ...state.parameters } } : {}),
      })),
    };
  }

  private specsOf(rules: Rule[]): Record<string, StateSpec> {
    const specs: Record<string, StateSpec> = {};
    for (const rule of rules) {
      if (rule.type !== 'state') continue;
      const spec = rule.spec as StateSpec | undefined;
      if (spec && spec.value_type) specs[rule.code] = spec;
    }

    return specs;
  }

  private stateAdd(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    tick: StateAddTick,
    operations: StateMutation[],
    increase: StateTickIncrease[],
  ): void {
    for (const row of this.fields.rowsOf(working.fields, code)) {
      const units = tick.per_unit === true ? this.unit(row) : 1;
      const amount = Math.floor(this.scalar(tick.amount, input, working, row) * units);
      if (amount <= 0) continue;
      const before = this.fields.totals(working.fields);
      const rowChain = working.fields[tick.target_state_code]?.rows[0]?.damageModifiers;
      const chain = rowChain && rowChain.length > 0 ? rowChain : working.plan.damageChains.get(tick.target_state_code);
      const applied = chain && chain.length > 0 ? this.applyChain(chain, amount) : amount;
      if (applied <= 0) continue;
      this.putState(input, working, tick.target_state_code, applied, null, undefined, operations);
      this.reportIncrease(input.rules, tick.target_state_code, before, working, increase);
    }
  }

  private stateRaise(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    tick: StateRaiseTick,
    startTotals: Map<string, number>,
    increase: StateTickIncrease[],
  ): void {
    if (tick.every <= 0) throw new Error('state_raise: шаг должен быть положительным');
    const source = this.specOf(input, working, code);
    const target = this.specOf(input, working, tick.target_state_code);
    if (!source || !target || source.value_type !== 'number' || target.value_type !== 'number') {
      throw new Error('state_raise: источник и цель должны быть number');
    }
    if (source.aggregation === 'independent' || target.aggregation === 'independent') {
      throw new Error('state_raise: independent-цель не поддерживается');
    }
    const totals = this.fields.totals(working.fields);
    const total = totals.get(code) ?? 0;
    const next = Math.max(0, Math.trunc(Math.max(0, total - (tick.offset ?? 0)) / tick.every));
    const previous = Math.max(
      0,
      Math.trunc(Math.max(0, (startTotals.get(code) ?? 0) - (tick.offset ?? 0)) / tick.every),
    );
    // Цель получает производную строку-вклад в `stateFields`; здесь только
    // отчёт о приросте, чтобы сработала проверка прироста (Воля).
    if (next <= previous) return;
    this.reportIncrease(input.rules, tick.target_state_code, startTotals, working, increase);
  }

  private valueStep(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    tick: StateValueStepTick,
    operations: StateMutation[],
  ): void {
    for (const row of this.fields.rowsOf(working.fields, code)) {
      const amount = this.scalar(tick.amount, input, working, row);
      const raw = this.rawRow(working.version, row);
      if (!raw) continue;
      if (tick.field === 'duration') {
        const duration = raw.parameters?.duration;
        if (typeof duration !== 'number') continue;
        const next = duration + amount;
        if (next <= 0) {
          this.removeRow(input, working, row, operations);
        } else {
          this.patchRow(input, working, row, { parameters: { duration: next } }, operations);
        }
        continue;
      }
      if (typeof raw.value !== 'number') continue;
      const next = raw.value + amount;
      if (tick.remove_at_zero === true && next <= 0) {
        this.removeRow(input, working, row, operations);
        continue;
      }
      const spec = this.specOf(input, working, code) ?? null;
      this.patchRow(input, working, row, { value: this.clamp(next, spec) }, operations);
    }
  }

  private parameterCheck(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    tick: StateParameterCheckTick,
    rolls: StateTickRoll[],
    operations: StateMutation[],
  ): void {
    for (const row of this.fields.rowsOf(working.fields, code)) {
      const current = row.parameters[tick.parameter];
      if (typeof current !== 'number') continue;
      const difficulty = tick.difficulty ? this.scalar(tick.difficulty, input, working, row) : 0;
      const rolled = this.roll(input, working.fields, tick.check_code, difficulty, rolls);
      if (!rolled || tick.on_success !== 'add_rating' || !rolled.success || rolled.rating <= 0) continue;
      const limit = tick.clamp_max === 'value' ? this.unit(row) : Math.floor(tick.clamp_max);
      const next = Math.min(limit, current + rolled.rating);
      if (next <= current) continue;
      this.patchRow(input, working, row, { parameters: { [tick.parameter]: next } }, operations);
    }
  }

  private stateCheck(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    tick: StateCheckTick,
    startTotals: Map<string, number>,
    rolls: StateTickRoll[],
    operations: StateMutation[],
  ): void {
    const total = this.fields.totals(working.fields).get(code) ?? 0;
    if (total < tick.at_least || tick.step <= 0) return;
    if ((tick.when ?? 'increased') !== 'always' && total <= (startTotals.get(code) ?? 0)) return;
    const difficulty = tick.difficulty.base ** Math.trunc((total - tick.at_least) / tick.step);
    const rolled = this.roll(input, working.fields, tick.check_code, difficulty, rolls);
    if (!rolled) return;
    const value = this.checkValue(tick, rolled);
    if (value === 0) return;
    const target = this.specOf(input, working, tick.target_state_code);
    if (!target) throw new Error('state_check: цель не найдена');
    if (target.value_type === 'flag' && tick.write !== 'success') {
      throw new Error('state_check: flag-цель пишется только по успеху');
    }
    const strength = target.maim === true ? Math.min(value, Math.max(0, Math.trunc(difficulty))) : value;
    if (target.maim === true && strength === 0) return;
    const flags =
      target.maim === true
        ? this.maimFlags(target.maim_thresholds ?? null, value)
        : { permanent: false, lethal: false, disfiguring: false };
    const maim = target.maim === true ? (input.maimSidecar?.(strength, flags) ?? undefined) : undefined;
    this.putState(
      input,
      working,
      tick.target_state_code,
      target.value_type === 'flag' ? null : strength,
      null,
      maim,
      operations,
    );
  }

  /** Флаги увечья тика: смертельность по провалу, если у карточки есть порог. */
  private maimFlags(
    thresholds: MaimThresholds | null,
    failure: number,
  ): Pick<InjuryOutcome, 'permanent' | 'lethal' | 'disfiguring'> {
    const limit = thresholds?.lethal_failure;

    return {
      permanent: false,
      lethal: typeof limit === 'number' && failure >= limit,
      disfiguring: false,
    };
  }

  private checkValue(tick: StateCheckTick, rolled: StateTickRoll): number {
    if (tick.write === 'rating') return rolled.rating > 0 ? rolled.rating : 0;
    if (tick.write === 'success') return rolled.success ? 1 : 0;

    return rolled.rating < 0 ? -rolled.rating : 0;
  }

  private dotRow(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    row: StateFieldRow,
    tick: DamageOverTimeTick,
    operations: StateMutation[],
  ): StateTickDamage | null {
    const period = typeof row.period === 'number' ? Math.max(1, row.period) : 1;
    const left = typeof row.parameters.period_left === 'number' ? row.parameters.period_left : period;
    if (period > 1) {
      const next = left - 1;
      if (next > 0) {
        this.patchRow(input, working, row, { parameters: { period_left: next } }, operations);

        return null;
      }
    }

    const amount = this.numeric(row.damage);
    let event: StateTickDamage | null = null;
    if (amount !== null) {
      const base = typeof amount === 'number' ? amount : amount.base;
      if (base > 0) {
        event = {
          stateRuleCode: row.stateRuleCode,
          amount: typeof amount === 'number' ? { base, size: 0 } : amount,
          damageTypeCode: this.damageType(row, tick),
          label: row.stateRuleCode,
        };
      }
    }

    const decay = row.decay;
    if (tick.damage.kind !== 'fixed' && decay) {
      const step = this.decayStep(decay);
      if (step) {
        this.decayRow(input, working, row, tick, step, period, operations);
      }
    } else if (period > 1) {
      this.patchRow(input, working, row, { parameters: { period_left: period } }, operations);
    }

    return event;
  }

  private decayStep(decay: StateDecay): DimensionalNumber | null {
    if (decay.kind === 'fixed') return new DimensionalNumber({ base: decay.value, size: 0 });
    if (decay.kind === 'dimensional') return new DimensionalNumber({ base: decay.base, size: decay.size });

    return null;
  }

  private decayRow(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    row: StateFieldRow,
    tick: DamageOverTimeTick,
    step: DimensionalNumber,
    period: number,
    operations: StateMutation[],
  ): void {
    const raw = this.rawRow(working.version, row);
    if (!raw) return;
    const parameter = tick.damage.kind === 'parameter' ? tick.damage.parameter : null;
    const value = parameter === null ? raw.value : raw.parameters?.[parameter];
    const numeric = this.numeric(value);
    if (numeric === null) return;
    const next =
      typeof numeric === 'number' ? numeric - step.toNumber() : new DimensionalNumber(numeric).subtract(step).value;
    if (typeof next === 'number' ? next <= 0 : next.base <= 0) {
      this.removeRow(input, working, row, operations);

      return;
    }
    if (parameter === null) {
      this.patchRow(
        input,
        working,
        row,
        {
          ...(typeof next === 'number' ? { value: next } : { dimensionalValue: next }),
          ...(period > 1 ? { parameters: { period_left: period } } : {}),
        },
        operations,
      );

      return;
    }
    this.patchRow(
      input,
      working,
      row,
      {
        parameters: {
          [parameter]: next,
          ...(period > 1 ? { period_left: period } : {}),
        },
      },
      operations,
    );
  }

  private putState(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    value: number | null,
    parameters: Record<string, unknown> | null,
    maim: StateMutation['maim'] | undefined,
    operations: StateMutation[],
  ): void {
    const spec = this.specOf(input, working, code);
    if (!spec) throw new Error(`Тик адресует неизвестное состояние «${code}»`);
    const rows = working.fields[code]?.rows ?? [];
    const stored = rows.find((row) => row.derived !== true && typeof row.id === 'number') ?? rows[0] ?? null;
    if (spec.aggregation === 'set') {
      this.putSet(input, working, code, spec, value, parameters, maim, stored, operations);

      return;
    }
    if (stored === null || spec.value_type === 'flag' || (spec.aggregation !== 'sum' && spec.aggregation !== 'max')) {
      const row: CharacterStateValue = {
        stateRuleCode: code,
        ...(value !== null && spec.value_type !== 'flag' ? { value } : {}),
        ...(parameters ? { parameters } : {}),
        ...(maim ? { maim } : {}),
      };
      this.refresh(input, working, { ...working.version, states: [...working.version.states, row] });
      operations.push({
        kind: 'putState',
        stateRuleCode: code,
        ...(value !== null && spec.value_type !== 'flag' ? { value } : {}),
      });

      return;
    }
    if (value === null) return;
    const current = typeof stored.value === 'number' ? stored.value : 0;
    const next = spec.aggregation === 'max' ? Math.max(current, value) : current + value;
    this.patchRow(
      input,
      working,
      stored,
      { value: this.clamp(next, spec), ...(parameters ? { parameters } : {}), ...(maim ? { maim } : {}) },
      operations,
    );
  }

  /** set: абсолютная замена одной строки, ноль снимает состояние. */
  private putSet(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    code: string,
    spec: StateSpec,
    value: number | null,
    parameters: Record<string, unknown> | null,
    maim: StateMutation['maim'] | undefined,
    stored: StateFieldRow | null,
    operations: StateMutation[],
  ): void {
    if (value === null) return;
    const clamped = this.clamp(value, spec);
    if (typeof clamped !== 'number') return;
    if (clamped === 0) {
      if (stored !== null) this.removeRow(input, working, stored, operations);

      return;
    }
    if (stored !== null) {
      this.patchRow(
        input,
        working,
        stored,
        { value: clamped, ...(parameters ? { parameters } : {}), ...(maim ? { maim } : {}) },
        operations,
      );

      return;
    }
    const row: CharacterStateValue = {
      stateRuleCode: code,
      value: clamped,
      ...(parameters ? { parameters } : {}),
      ...(maim ? { maim } : {}),
    };
    this.refresh(input, working, { ...working.version, states: [...working.version.states, row] });
    operations.push({ kind: 'putState', stateRuleCode: code, value: clamped });
  }

  private patchRow(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    row: StateFieldRow,
    patch: Partial<CharacterStateValue>,
    operations: StateMutation[],
  ): void {
    const index = this.indexOfRow(working.version, row);
    if (index < 0) return;
    const current = working.version.states[index];
    const next: CharacterStateValue = { ...current, ...patch };
    if (patch.parameters) next.parameters = { ...(current.parameters ?? {}), ...patch.parameters };
    const states = [...working.version.states];
    states[index] = next;
    this.refresh(input, working, { ...working.version, states });
    operations.push({
      kind: 'patchState',
      stateRuleCode: row.stateRuleCode,
      ...(row.id !== undefined ? { id: row.id } : {}),
      ...(row.runtimeId !== undefined ? { runtimeId: row.runtimeId } : {}),
      ...(patch.value !== undefined ? { value: patch.value } : {}),
      ...(patch.parameters ? { parameters: patch.parameters } : {}),
    });
  }

  private removeRow(
    input: StateTickInput,
    working: StateTickWorkingCopy,
    row: StateFieldRow,
    operations: StateMutation[],
  ): void {
    const index = this.indexOfRow(working.version, row);
    if (index < 0) return;
    const states = [...working.version.states];
    states.splice(index, 1);
    this.refresh(input, working, { ...working.version, states });
    operations.push({
      kind: 'removeState',
      stateRuleCode: row.stateRuleCode,
      ...(row.id !== undefined ? { id: row.id } : {}),
      ...(row.runtimeId !== undefined ? { runtimeId: row.runtimeId } : {}),
    });
  }

  private sameRow(state: CharacterStateValue, row: StateFieldRow): boolean {
    if (row.id !== undefined && state.id === row.id) return true;

    return row.runtimeId !== undefined && state.runtimeId === row.runtimeId;
  }

  /** Индекс строки: id/runtimeId, а без них — единственная строка этого кода. */
  private indexOfRow(version: CharacterVersion, row: StateFieldRow): number {
    const exact = version.states.findIndex((state) => this.sameRow(state, row));
    if (exact >= 0 || row.id !== undefined || row.runtimeId !== undefined) return exact;
    const candidates = version.states
      .map((state, index) => ({ state, index }))
      .filter((entry) => entry.state.stateRuleCode === row.stateRuleCode);

    return candidates.length === 1 ? (candidates[0]?.index ?? -1) : -1;
  }

  private rawRow(version: CharacterVersion, row: StateFieldRow): CharacterStateValue | null {
    const index = this.indexOfRow(version, row);

    return index >= 0 ? (version.states[index] ?? null) : null;
  }

  private scalar(
    formula: ScalarFormula,
    input: StateTickInput,
    working: StateTickWorkingCopy,
    row: StateFieldRow,
  ): number {
    const context: FormulaContext = {
      ...input.context,
      stateRows: this.rowsMap(working.fields),
      stateTotals: this.fields.totals(working.fields),
      stateRow: this.view(row),
    };

    return this.formula.evaluateScalar(formula, context);
  }

  private roll(
    input: StateTickInput,
    fields: StateFields,
    checkCode: string,
    difficulty: number,
    rolls: StateTickRoll[],
  ): StateTickRoll | null {
    if (!input.resolveCheck) return null;
    const rolled = input.resolveCheck(checkCode, difficulty, fields);
    if (!rolled) return null;
    const label = input.rules.find((rule) => rule.code === checkCode && rule.type === 'check')?.name ?? checkCode;
    const result: StateTickRoll = { checkCode, label, difficulty, rating: rolled.rating, success: rolled.success };
    rolls.push(result);

    return result;
  }

  private specOf(input: StateTickInput, working: StateTickWorkingCopy, code: string): StateSpec | null {
    const fromPlan = working.plan.specs.get(code);
    if (fromPlan) return fromPlan;
    const rule = input.rules.find((candidate) => candidate.code === code && candidate.type === 'state');
    const spec = rule?.spec as StateSpec | undefined;

    return spec && spec.value_type ? spec : null;
  }

  private rowsMap(fields: StateFields): Map<string, StateRowView[]> {
    const rows = new Map<string, StateRowView[]>();
    for (const [code, entry] of Object.entries(fields)) {
      rows.set(
        code,
        entry.rows.map((row) => this.view(row)),
      );
    }

    return rows;
  }

  private view(row: StateFieldRow): StateRowView {
    const view: StateRowView = { code: row.stateRuleCode, parameters: row.parameters };
    if (typeof row.value === 'number') view.value = row.value;
    if (row.value !== null && typeof row.value === 'object') view.dimensionalValue = row.value;
    if (row.derived === true) view.derived = true;

    return view;
  }

  private unit(row: StateFieldRow): number {
    return typeof row.value === 'number' ? row.value : 1;
  }

  private clamp(value: number, spec: StateSpec | null): number {
    if (!spec) return value;
    let result = value;
    if (typeof spec.value_min === 'number') result = Math.max(result, spec.value_min);
    if (typeof spec.value_max === 'number') result = Math.min(result, spec.value_max);

    return result;
  }

  private reportIncrease(
    rules: Rule[],
    code: string,
    before: Map<string, number>,
    working: StateTickWorkingCopy,
    increase: StateTickIncrease[],
  ): void {
    const from = before.get(code) ?? 0;
    const to = this.fields.totals(working.fields).get(code) ?? 0;
    if (to <= from) return;
    const spec = rules.find((rule) => rule.code === code && rule.type === 'state')?.spec as StateSpec | undefined;
    increase.push({ code, before: from, after: to, checkCode: spec?.increase_check_code ?? null });
  }

  private applyChain(chain: { operation: string; value: number }[], base: number): number {
    let result = base;
    for (const operation of chain) {
      if (operation.operation === 'multiply') result *= operation.value;
      else if (operation.operation === 'divide' && operation.value !== 0) result = Math.trunc(result / operation.value);
      else if (operation.operation === 'add') result += operation.value;
      else if (operation.operation === 'subtract') result -= operation.value;
      else if (operation.operation === 'set') result = operation.value;
    }

    return result;
  }

  private damageType(row: StateFieldRow, tick: DamageOverTimeTick): string {
    const fromRow = row.parameters.damage_type_code;
    if (typeof fromRow === 'string' && fromRow !== '') return fromRow;
    if (tick.damage_type_code) return tick.damage_type_code;

    throw new Error('damage_over_time: тип урона не задан');
  }

  private dotTick(spec: StateSpec): DamageOverTimeTick | null {
    for (const tick of spec.ticks ?? []) {
      if (tick.type === 'damage_over_time') return tick;
    }

    return null;
  }

  private numeric(value: unknown): number | { base: number; size: number } | null {
    if (typeof value === 'number') return value;
    if (value && typeof value === 'object') {
      const pair = value as { base?: unknown; size?: unknown };
      if (typeof pair.base === 'number' && typeof pair.size === 'number') {
        return { base: pair.base, size: pair.size };
      }
    }

    return null;
  }
}
