import { describe, expect, it } from 'vitest';
import { GameNpcTagColorPaletteService } from '@/modules/Roleplay/Game/Service/GameNpcTagColorPaletteService';
import { NPC_TAG_PALETTE } from '@/modules/Roleplay/Game/Constant/Npc/NPC_TAG_PALETTE';

const service = new GameNpcTagColorPaletteService();

describe('GameNpcTagColorPaletteService', () => {
  it('нормализует HEX к #RRGGBB верхнего регистра', () => {
    expect(service.normalizeColor(' #aabbcc ')).toBe('#AABBCC');
    expect(service.normalizeColor('aabbcc')).toBeNull();
    expect(service.normalizeColor('#12345')).toBeNull();
  });

  it('«Случайный» не возвращает уже занятые оттенки', () => {
    const used = NPC_TAG_PALETTE.slice(0, -1);
    for (let attempt = 0; attempt < 20; attempt++) {
      expect(used).not.toContain(service.pickFreeColor(used));
    }
  });
});
