import { describe, expect, it } from 'vitest';
import { UI_COLOR_PALETTE } from '@/modules/Core/UI/Constant/Color/UI_COLOR_PALETTE';
import { ColorPaletteService } from '@/modules/Core/UI/Service/ColorPaletteService';

const service = new ColorPaletteService();

describe('ColorPaletteService', () => {
  it('нормализует HEX к #RRGGBB верхнего регистра', () => {
    expect(service.normalizeColor(' #aabbcc ')).toBe('#AABBCC');
    expect(service.normalizeColor('aabbcc')).toBeNull();
    expect(service.normalizeColor('#12345')).toBeNull();
  });

  it('«Случайный» не возвращает уже занятые оттенки', () => {
    const used = UI_COLOR_PALETTE.slice(0, -1);
    for (let attempt = 0; attempt < 20; attempt += 1) {
      expect(used).not.toContain(service.pickFreeColor(used));
    }
  });
});
