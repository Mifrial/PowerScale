import { describe, expect, it } from 'vitest';
import { CharacterAppearanceService } from '@/modules/Roleplay/Character/Service/CharacterAppearanceService';
import { CHARACTER_APPEARANCE_PALETTE } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PALETTE';
import { CHARACTER_APPEARANCE_PACKS } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PACKS';

describe('CharacterAppearanceService', () => {
  const service = new CharacterAppearanceService();

  it('разбирает манекен и набор', () => {
    expect(service.parse({ variant: 'mannequin', color: 0x123456, packCode: null })).toEqual({
      variant: 'mannequin',
      color: 0x123456,
      packCode: null,
    });
    expect(service.parse({ variant: 'pack', color: null, packCode: 'dragonborn' })).toEqual({
      variant: 'pack',
      color: null,
      packCode: 'dragonborn',
    });
  });

  it('отбрасывает мусор: чужой набор, цвет вне палитры, пустое значение', () => {
    expect(service.parse(null)).toBeNull();
    expect(service.parse('mannequin')).toBeNull();
    expect(service.parse({ variant: 'pack', packCode: 'unknown' })).toBeNull();
    expect(service.parse({ variant: 'mannequin', color: -1 })).toBeNull();
    expect(service.parse({ variant: 'mannequin', color: 0x1000000 })).toBeNull();
    expect(service.parse({ variant: 'mannequin', color: 1.5 })).toBeNull();
    expect(service.parse({ variant: 'dragon' })).toBeNull();
  });

  it('для листа без выбора даёт стабильный цвет из палитры по id', () => {
    const first = service.resolve(null, 7);
    const second = service.resolve(undefined, 7);

    expect(first).toEqual(second);
    expect(first.variant).toBe('mannequin');
    expect(first.color).toBe(CHARACTER_APPEARANCE_PALETTE[7 % CHARACTER_APPEARANCE_PALETTE.length]);
    expect(service.resolve(null, 8)).not.toEqual(first);
  });

  it('сохранённый выбор важнее запасного цвета', () => {
    expect(service.resolve({ variant: 'pack', color: null, packCode: 'dragonborn' }, 3)).toEqual({
      variant: 'pack',
      color: null,
      packCode: 'dragonborn',
    });
  });

  it('случайный цвет всегда из палитры', () => {
    for (let i = 0; i < 50; i += 1) {
      expect(CHARACTER_APPEARANCE_PALETTE).toContain(service.random().color);
    }
  });

  it('достаёт id листа из ключа черновика', () => {
    expect(service.seedOfDraftKey('character:12')).toBe(12);
    expect(service.seedOfDraftKey('npc:7')).toBe(7);
    expect(service.seedOfDraftKey(null)).toBe(0);
    expect(service.seedOfDraftKey('character:abc')).toBe(0);
  });

  it('сравнивает выбор по значению', () => {
    const left = { variant: 'mannequin' as const, color: 1, packCode: null };

    expect(service.isSame(left, { ...left })).toBe(true);
    expect(service.isSame(left, { variant: 'mannequin', color: 2, packCode: null })).toBe(false);
    expect(service.isSame(null, null)).toBe(true);
    expect(service.isSame(left, null)).toBe(false);
  });

  it('каталог наборов не пуст и без дублей кодов', () => {
    const codes = CHARACTER_APPEARANCE_PACKS.map((pack) => pack.code);

    expect(codes.length).toBeGreaterThan(0);
    expect(new Set(codes).size).toBe(codes.length);
  });
});
