import { describe, expect, it } from 'vitest';
import { mockLineageImport } from '@/modules/Roleplay/Rule/Mock/mockLineageImport';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import { ConcomitantRiderViewService } from '@/modules/Roleplay/Game/Service/ConcomitantRiderViewService';

const service = new ConcomitantRiderViewService();

function rule(code: string, name: string, type: Rule['type'], spec?: Rule['spec']): Rule {
  return {
    id: null,
    code,
    type,
    name,
    description: '',
    spaceId: 1,
    spec,
    mechanics: [],
    createdAt: 1,
  };
}

function rider(overrides: Partial<ConcomitantRider>): ConcomitantRider {
  return {
    actionCode: 'dragon-blood',
    progress: 0,
    required: 0,
    kind: null,
    codes: [],
    ...overrides,
  };
}

describe('ConcomitantRiderViewService (G4b)', () => {
  it('считает счётчик для points и turn, при required = 0 показывает набранное', () => {
    const rows = service.rows(
      [
        rider({ progress: 2, required: 2, kind: 'points' }),
        rider({ progress: 1, required: 3, kind: 'turn' }),
        rider({ progress: 2, required: 0, kind: null }),
      ],
      mockLineageImport,
    );

    expect(rows.map((row) => row.progressLabel)).toEqual(['2 / 2 ОД', '1 / 3 ОД', 'набрано 2 ОД']);
  });

  it('берёт имя карточки из правил ревизии и оставляет код при отсутствии правила', () => {
    const [known] = service.rows([rider({ actionCode: 'dragon-blood' })], mockLineageImport);
    const [unknown] = service.rows([rider({ actionCode: 'unknown-card' })], mockLineageImport);

    expect(known.actionName).toBe('Даргран Блют');
    expect(unknown.actionName).toBe('unknown-card');
  });

  it('подписывает код эффектами состояния из каталога lineage', () => {
    const strength = rule('strength', 'Сила', 'characteristic');
    const [row] = service.rows([rider({ codes: ['lineage-strength'] })], [strength, ...mockLineageImport]);

    expect(row.codes).toEqual([{ code: 'lineage-strength', label: 'Модификатор: Сила +3' }]);
    expect(row.codesLabel).toBe('Модификатор: Сила +3');
  });

  it('ищет код в каталоге любого состояния и склеивает эффекты через «; »', () => {
    const strength = rule('strength', 'Сила', 'characteristic');
    const actionPoints = rule('action-points', 'ОД', 'resource');
    const otherState = rule('other-lineage', 'Иная родословная', 'state', {
      value_type: 'flag',
      aggregation: 'max',
      effects: [],
      effects_by_code: {
        'other-code': [
          { type: 'characteristic_modify', characteristic_code: 'strength', amount: 1 },
          { type: 'resource_limit_modify', resource_code: 'action-points', amount: 1 },
        ],
      },
    });

    const [row] = service.rows([rider({ codes: ['other-code'] })], [strength, actionPoints, otherState]);

    expect(row.codes[0].label).toBe('Модификатор: Сила +1; Лимит ресурса ОД +1');
  });

  it('склеивает подписи разных кодов через запятую', () => {
    const strength = rule('strength', 'Сила', 'characteristic');
    const skin = rule('skin', 'Кожа', 'item');
    const strengthening = rule('strengthening', 'Усиление', 'source');
    const [row] = service.rows(
      [rider({ codes: ['lineage-strength', 'lineage-defense'] })],
      [strength, skin, strengthening, ...mockLineageImport],
    );

    expect(row.codesLabel).toBe('Модификатор: Сила +3, Слот защиты 4 у «Кожа» (надёжность 10, источник Усиление)');
  });

  it('подписывает код из ticks_by_code, если эффектов у него нет', () => {
    const exhaustion = rule('exhaustion', 'Истощение', 'state');
    const [row] = service.rows([rider({ codes: ['lineage-energy'] })], [exhaustion, ...mockLineageImport]);

    expect(row.codes).toEqual([{ code: 'lineage-energy', label: 'Снимает 1 с «Истощение»' }]);
  });

  it('оставляет код без подписи, если каталог его не знает', () => {
    const [row] = service.rows([rider({ codes: ['unknown-code'] })], mockLineageImport);

    expect(row.codes).toEqual([{ code: 'unknown-code', label: 'unknown-code' }]);
    expect(row.codesLabel).toBe('unknown-code');
  });
});
