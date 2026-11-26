import { describe, expect, it } from 'vitest';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import { attachRows, attachSummary } from '@/modules/Roleplay/Game/Utils/gamePackAttachment';

function pack(id: number, active = true): BestiaryPack {
  return { id, name: `Набор ${id}`, active } as BestiaryPack;
}

function variation(id: number, packId: number, active = true): BestiaryPackVariation {
  return { id, packId, active, packActive: true } as BestiaryPackVariation;
}

function view(p: BestiaryPack, variations: BestiaryPackVariation[]): BestiaryPackView {
  return { pack: p, variations } as unknown as BestiaryPackView;
}

function attached(packId: number, id: number): BestiaryPackAttachment {
  return { packId, id } as BestiaryPackAttachment;
}

describe('gamePackAttachment', () => {
  it('не предлагает набор, у которого уже есть подключённая вариация', () => {
    const rows = attachRows(
      [pack(1), pack(2), pack(3)],
      [view(pack(1), [variation(10, 1), variation(11, 1)]), view(pack(2), [variation(20, 2)])],
      [attached(1, 10)],
    );

    expect(rows.map((row) => row.pack.id)).toEqual([2]);
    expect(rows[0]?.defaultVariationId).toBe(20);
  });

  it('пропускает неактивные наборы и вариации', () => {
    const rows = attachRows(
      [pack(1), pack(2, false), pack(3)],
      [
        view(pack(1), [variation(10, 1, false)]),
        view(pack(2), [variation(20, 2)]),
        view(pack(3), [variation(30, 3), variation(31, 3)]),
      ],
      [],
    );

    expect(rows.map((row) => row.pack.id)).toEqual([3]);
    expect(rows[0]?.variations.map((item) => item.id)).toEqual([30, 31]);
  });

  it('сводка называет удачные и неудачные подключения', () => {
    expect(attachSummary(2, [])).toBe('Подключено наборов: 2');
    expect(attachSummary(1, ['Набор 3: нет доступа'])).toBe('Подключено наборов: 1. Не удалось: Набор 3: нет доступа');
  });
});
