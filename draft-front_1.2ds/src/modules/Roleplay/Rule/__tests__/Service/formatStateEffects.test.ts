import { describe, it, expect } from 'vitest';
import { formatStateEffectsService } from '@/modules/Roleplay/Rule/Service/Instance/formatStateEffectsService';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';

const labels: Record<string, string> = {
  'magic-damage': 'магический урон',
  lineage: 'Родословная',
  skin: 'Кожа',
  strengthening: 'Усиление',
};
const nameByCode = (code: string): string => labels[code] ?? code;

describe('FormatStateEffectsService: resistance и defense', () => {
  it('подписывает сопротивление с типом, источником и внутренним уроном', () => {
    const effect: StateEffect = {
      type: 'resistance',
      damage_type_code: 'magic-damage',
      value: { base: 3, size: 0 },
      source_code: 'lineage',
      protects_internal: true,
    };

    expect(formatStateEffectsService.stateEffectLabel(effect, nameByCode)).toBe(
      '+3 сопротивления магии от «Родословная», внутренний урон',
    );
  });

  it('подписывает слой защиты с надёжностью и без износа', () => {
    const durable: StateEffect = {
      type: 'defense',
      value: { base: 4, size: 0 },
      durability: 2,
      source_code: 'lineage',
    };
    const permanent: StateEffect = {
      type: 'defense',
      value: { base: 4, size: 0 },
      durability: null,
      source_code: 'lineage',
    };

    expect(formatStateEffectsService.stateEffectLabel(durable, nameByCode)).toBe(
      '+4 защиты от «Родословная», надёжность 2',
    );
    expect(formatStateEffectsService.stateEffectLabel(permanent, nameByCode)).toBe(
      '+4 защиты от «Родословная», без износа',
    );
  });

  it('подписывает слот защиты предмета', () => {
    const effect: StateEffect = {
      type: 'defense_slot',
      target_item_code: 'skin',
      value: { base: 4, size: 0 },
      durability: 10,
      source_code: 'strengthening',
    };

    expect(formatStateEffectsService.stateEffectLabel(effect, nameByCode)).toBe('+4 защиты от «Усиление» (Кожа)');
  });
});
