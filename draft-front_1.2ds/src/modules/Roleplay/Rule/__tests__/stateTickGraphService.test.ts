import { describe, expect, it } from 'vitest';
import { StateTickGraphService } from '@/modules/Roleplay/Rule/Service/StateTickGraphService';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

const state = (ticks: StateSpec['ticks']): StateSpec => ({
  value_type: 'number',
  aggregation: 'sum',
  ticks,
});

describe('StateTickGraphService', () => {
  it('orders states by tick targets and independent codes by code', () => {
    const service = new StateTickGraphService();
    const order = service.order({
      maim: state([]),
      exhaustion: state([]),
      'blood-loss': state([
        { type: 'state_raise', target_state_code: 'exhaustion', every: 10 },
        {
          type: 'state_check',
          check_code: 'check-injury',
          target_state_code: 'maim',
          at_least: 40,
          step: 10,
          difficulty: { kind: 'exponential', base: 2 },
          write: 'failure',
        },
      ]),
      wound: state([{ type: 'state_add', target_state_code: 'blood-loss', amount: { type: 'fixed', value: 1 } }]),
      burning: state([{ type: 'damage_over_time', damage: { kind: 'value' } }]),
    });

    expect(order).toEqual(['burning', 'wound', 'blood-loss', 'exhaustion', 'maim']);
  });

  it('includes a referenced code without a spec', () => {
    const service = new StateTickGraphService();

    expect(
      service.order({
        wound: state([{ type: 'state_add', target_state_code: 'blood-loss', amount: { type: 'fixed', value: 1 } }]),
      }),
    ).toEqual(['wound', 'blood-loss']);
  });

  it('rejects a cycle', () => {
    const service = new StateTickGraphService();

    expect(() =>
      service.order({
        a: state([{ type: 'state_add', target_state_code: 'b', amount: { type: 'fixed', value: 1 } }]),
        b: state([{ type: 'state_add', target_state_code: 'a', amount: { type: 'fixed', value: 1 } }]),
      }),
    ).toThrow(/cycle/);
  });

  it('orders a formula reference before its reader', () => {
    const service = new StateTickGraphService();
    const order = service.order({
      poisoning: state([
        {
          type: 'state_value_step',
          field: 'duration',
          amount: { type: 'state_total', state_code: 'wound' },
        },
      ]),
      wound: state([{ type: 'state_value_step', field: 'value', amount: { type: 'fixed', value: -1 } }]),
    });

    expect(order).toEqual(['wound', 'poisoning']);
  });

  it('does not add an edge for the reader own code', () => {
    const service = new StateTickGraphService();

    expect(
      service.order({
        burning: state([
          {
            type: 'state_value_step',
            field: 'value',
            amount: { type: 'state_total', state_code: 'burning' },
          },
        ]),
      }),
    ).toEqual(['burning']);
  });

  it('orders a state before the target of its code tick', () => {
    const service = new StateTickGraphService();
    const order = service.order({
      exhaustion: state([]),
      lineage: {
        value_type: 'flag',
        aggregation: 'max',
        ticks_by_code: {
          'lineage-energy': [
            {
              type: 'state_remove',
              target_state_code: 'exhaustion',
              amount: { type: 'fixed', value: 1 },
            },
          ],
        },
      },
    });

    expect(order).toEqual(['lineage', 'exhaustion']);
  });
});
