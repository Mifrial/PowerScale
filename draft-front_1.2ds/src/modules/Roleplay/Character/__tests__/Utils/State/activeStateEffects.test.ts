import { describe, it, expect } from 'vitest';
import { activeStateEffects } from '@/modules/Roleplay/Character/Utils/State/activeStateEffects';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';

const strength: StateEffect = { type: 'characteristic_modify', characteristic_code: 'strength', amount: 3 };
const dexterity: StateEffect = { type: 'characteristic_modify', characteristic_code: 'dexterity', amount: 3 };
const magic: StateEffect = { type: 'characteristic_modify', characteristic_code: 'magic-power', amount: 3 };
const resistance: StateEffect = {
  type: 'resistance',
  damage_type_code: 'magic-damage',
  value: { base: 3, size: 0 },
  source_code: 'lineage',
};

const lineageSpec = (overrides: Partial<StateSpec> = {}): StateSpec => ({
  value_type: 'flag',
  aggregation: 'max',
  parameters: [{ code: 'codes', type: 'code', max_choices: 2, default: [] }],
  effects_by_code: {
    'lineage-resistance': [resistance],
    'lineage-strength': [strength],
    'lineage-dexterity': [dexterity],
    'lineage-magic': [magic],
  },
  ...overrides,
});

describe('activeStateEffects', () => {
  it('без выбора отдаёт только базовые эффекты', () => {
    const spec = lineageSpec({ effects: [strength] });

    expect(activeStateEffects(spec, {})).toEqual([strength]);
  });

  it('добавляет эффекты выбранных кодов в порядке выбора', () => {
    const spec = lineageSpec();

    expect(activeStateEffects(spec, { codes: ['lineage-dexterity', 'lineage-resistance'] })).toEqual([
      dexterity,
      resistance,
    ]);
  });

  it('игнорирует мусорные значения, повторы и неизвестные коды', () => {
    const spec = lineageSpec();

    expect(
      activeStateEffects(spec, {
        codes: ['lineage-strength', 'lineage-strength', '', 42, null, 'unknown', 'lineage-magic'],
      }),
    ).toEqual([strength, magic]);
  });

  it('не выходит за max_choices', () => {
    const spec = lineageSpec();

    expect(activeStateEffects(spec, { codes: ['lineage-strength', 'lineage-dexterity', 'lineage-magic'] })).toEqual([
      strength,
      dexterity,
    ]);
  });

  it('без параметра code или каталога отдаёт только базовые эффекты', () => {
    const withoutCodeParameter = lineageSpec({ parameters: [{ code: 'duration', type: 'duration' }] });
    const withoutCatalog = lineageSpec({ effects_by_code: undefined });

    expect(activeStateEffects(withoutCodeParameter, { codes: ['lineage-strength'] })).toEqual([]);
    expect(activeStateEffects(withoutCatalog, { codes: ['lineage-strength'] })).toEqual([]);
  });

  it('устойчив к отсутствию спеки и значения неверного типа', () => {
    const spec = lineageSpec();

    expect(activeStateEffects(null, null)).toEqual([]);
    expect(activeStateEffects(spec, { codes: 'lineage-strength' })).toEqual([]);
  });
});
