import { describe, expect, it } from 'vitest';
import { StateInstanceViewService } from '@/modules/Roleplay/Character/Service/StateInstanceViewService';
import { mockLineageImport } from '@/modules/Roleplay/Rule/Mock/mockLineageImport';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

const service = new StateInstanceViewService();
const lineage = mockLineageImport.find((rule) => rule.code === 'lineage');
if (!lineage) throw new Error('mockLineageImport: нет правила lineage');
const spec = lineage.spec as StateSpec;
const names: Record<string, string> = {
  strength: 'Сила',
  skin: 'Кожа',
  strengthening: 'Усиление',
};
const nameByCode = (code: string): string => names[code] ?? code;

describe('StateInstanceViewService', () => {
  it('показывает срок в ходах', () => {
    expect(service.duration({ duration: 1 })).toBe(1);
    expect(service.durationLabel({ duration: 1 })).toBe('1 ход');
    expect(service.durationLabel({ duration: 2 })).toBe('2 хода');
    expect(service.durationLabel({ duration: 5 })).toBe('5 ходов');
    expect(service.durationLabel({})).toBeNull();
  });

  it('подписывает выбранные коды каталога эффектами', () => {
    const rows = service.selections(spec, { codes: ['lineage-strength', 'lineage-defense'] }, nameByCode);

    expect(rows.map((row) => row.code)).toEqual(['lineage-strength', 'lineage-defense']);
    expect(rows[0].label).toBe('Модификатор: Сила +3');
    expect(rows[1].label).toBe('Слот защиты 4 у «Кожа» (надёжность 10, источник Усиление)');
  });

  it('не подставляет коды правил в логику: читает только параметры типа code', () => {
    const other = {
      value_type: 'flag',
      aggregation: 'max',
      parameters: [{ code: 'codes', type: 'code', default: [] }],
      effects_by_code: {
        alpha: [{ type: 'characteristic_modify', characteristic_code: 'strength', amount: 1 }],
      },
    } as StateSpec;

    expect(service.selections(other, { codes: ['alpha'] }, nameByCode)).toEqual([
      { code: 'alpha', label: 'Модификатор: Сила +1' },
    ]);
  });

  it('оставляет код без подписи, если каталог его не знает', () => {
    expect(service.codeLabel(spec, 'unknown', nameByCode)).toBe('unknown');
  });
});
