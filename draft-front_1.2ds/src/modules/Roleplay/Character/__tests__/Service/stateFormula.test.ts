import { describe, expect, it } from 'vitest';
import type { FormulaContext, StateRowView } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';

const service = new FormulaEvaluationService();

const base: FormulaContext = {
  characteristicValues: new Map(),
  abilityLevels: new Map(),
};

const withRows = (rows: Record<string, StateRowView[]>, totals: Record<string, number> = {}): FormulaContext => ({
  ...base,
  stateRows: new Map(Object.entries(rows)),
  stateTotals: new Map(Object.entries(totals)),
});

describe('FormulaEvaluationService: состояния', () => {
  it('state_field читает строку по коду и размерное значение', () => {
    const context = withRows({ wound: [{ code: 'wound', dimensionalValue: { base: 2, size: 1 } }] });

    expect(service.evaluate({ type: 'state_field', state_code: 'wound', field: 'value' }, context)).toBe(4);
  });

  it('state_field без кода читает текущую строку и параметры', () => {
    const context: FormulaContext = {
      ...base,
      stateRow: { code: 'wound', value: 5, parameters: { bandage: 2 } },
    };

    expect(service.evaluate({ type: 'state_field', field: 'value' }, context)).toBe(5);
    expect(service.evaluate({ type: 'state_field', field: 'parameters.bandage' }, context)).toBe(2);
  });

  it('state_field без строки — ошибка', () => {
    expect(() => service.evaluate({ type: 'state_field', field: 'value' }, base)).toThrow(/state_field/);
  });

  it('отсутствующий параметр — ошибка, а не ноль', () => {
    const context = withRows({ wound: [{ code: 'wound', value: 3 }] });

    expect(() =>
      service.evaluate({ type: 'state_field', state_code: 'wound', field: 'parameters.clotting' }, context),
    ).toThrow();
  });

  it('несколько строк independent-состояния — ошибка', () => {
    const context = withRows({
      wound: [
        { code: 'wound', value: 1 },
        { code: 'wound', value: 2 },
      ],
    });

    expect(() => service.evaluate({ type: 'state_field', state_code: 'wound', field: 'value' }, context)).toThrow(
      /independent/,
    );
  });

  it('target_field читает цель state_modify', () => {
    const context: FormulaContext = {
      ...base,
      targetState: { code: 'poisoning', value: 3, parameters: { strength: 2 } },
    };

    expect(service.evaluate({ type: 'target_field', field: 'parameters.strength' }, context)).toBe(2);
  });

  it('target_field без цели — ошибка', () => {
    expect(() => service.evaluate({ type: 'target_field', field: 'value' }, base)).toThrow(/target_field/);
  });

  it('state_total: нет кода — 0, есть — итог', () => {
    expect(service.evaluate({ type: 'state_total', state_code: 'blood-loss' }, base)).toBe(0);
    expect(service.evaluate({ type: 'state_total', state_code: 'blood-loss' }, withRows({}, { 'blood-loss': 7 }))).toBe(
      7,
    );
  });

  it('арифметика, min/max, clamp и floor_div', () => {
    expect(
      service.evaluate(
        {
          type: 'subtract',
          items: [
            { type: 'fixed', value: 10 },
            { type: 'fixed', value: 3 },
          ],
        },
        base,
      ),
    ).toBe(7);
    expect(
      service.evaluate(
        {
          type: 'multiply',
          items: [
            { type: 'fixed', value: 2 },
            { type: 'fixed', value: 3 },
            { type: 'fixed', value: 4 },
          ],
        },
        base,
      ),
    ).toBe(24);
    expect(
      service.evaluate(
        {
          type: 'min',
          items: [
            { type: 'fixed', value: 5 },
            { type: 'fixed', value: 2 },
          ],
        },
        base,
      ),
    ).toBe(2);
    expect(
      service.evaluate(
        {
          type: 'max',
          items: [
            { type: 'fixed', value: 5 },
            { type: 'fixed', value: 2 },
          ],
        },
        base,
      ),
    ).toBe(5);
    expect(
      service.evaluate(
        {
          type: 'clamp',
          value: { type: 'fixed', value: 9 },
          min: { type: 'fixed', value: 1 },
          max: { type: 'fixed', value: 4 },
        },
        base,
      ),
    ).toBe(4);
    expect(
      service.evaluate(
        { type: 'floor_div', dividend: { type: 'fixed', value: 10 }, divisor: { type: 'fixed', value: 3 } },
        base,
      ),
    ).toBe(3);
  });

  it('деление на ноль — ошибка', () => {
    expect(() =>
      service.evaluate(
        { type: 'floor_div', dividend: { type: 'fixed', value: 10 }, divisor: { type: 'fixed', value: 0 } },
        base,
      ),
    ).toThrow(/делитель/);
  });

  it('if: is_set, is_true, gte и state_present', () => {
    const row = (parameters: Record<string, unknown>): FormulaContext => ({
      ...base,
      stateRow: { code: 'wound', value: 3, parameters },
    });

    expect(
      service.evaluate(
        {
          type: 'if',
          condition: { type: 'is_set', field: 'parameters.heldBy' },
          then: { type: 'fixed', value: 1 },
          else: { type: 'fixed', value: 0 },
        },
        row({ heldBy: null }),
      ),
    ).toBe(0);
    expect(
      service.evaluate(
        {
          type: 'if',
          condition: { type: 'is_set', field: 'parameters.heldBy' },
          then: { type: 'fixed', value: 1 },
          else: { type: 'fixed', value: 0 },
        },
        row({ heldBy: { kind: 'npc', id: 4 } }),
      ),
    ).toBe(1);
    expect(
      service.evaluate(
        {
          type: 'if',
          condition: { type: 'is_true', field: 'parameters.aided' },
          then: { type: 'fixed', value: 2 },
          else: { type: 'fixed', value: 0 },
        },
        row({ aided: true }),
      ),
    ).toBe(2);
    expect(
      service.evaluate(
        {
          type: 'if',
          condition: {
            type: 'gte',
            left: { type: 'fixed', value: 5 },
            right: { type: 'fixed', value: 3 },
          },
          then: { type: 'fixed', value: 4 },
          else: { type: 'fixed', value: 0 },
        },
        base,
      ),
    ).toBe(4);
    expect(
      service.evaluate(
        {
          type: 'if',
          condition: { type: 'state_present', state_code: 'poisoning' },
          then: { type: 'fixed', value: 3 },
          else: { type: 'fixed', value: 0 },
        },
        withRows({ poisoning: [{ code: 'poisoning', value: 1, derived: true }] }),
      ),
    ).toBe(0);
    expect(
      service.evaluate(
        {
          type: 'if',
          condition: { type: 'state_present', state_code: 'poisoning' },
          then: { type: 'fixed', value: 3 },
          else: { type: 'fixed', value: 0 },
        },
        withRows({ poisoning: [{ code: 'poisoning', value: 1 }] }),
      ),
    ).toBe(3);
  });
});
