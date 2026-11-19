import { describe, expect, it } from 'vitest';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import { NpcTagsFieldTypeInterpreter } from '@/modules/Roleplay/Game/Service/Field/NpcTagsFieldTypeInterpreter';

const field: FilterField = {
  key: 'tags',
  label: 'Теги',
  type: 'npc-tags',
  options: [
    { label: 'Торговец', value: 'торговец', color: '#42B883' },
    { label: 'Наёмник', value: 'наёмник', color: '#E05260' },
  ],
};

const interpreter = new NpcTagsFieldTypeInterpreter();

describe('NpcTagsFieldTypeInterpreter', () => {
  it('активен только при непустом массиве кодов', () => {
    expect(interpreter.isActive(field, ['торговец'])).toBe(true);
    expect(interpreter.isActive(field, [])).toBe(false);
    expect(interpreter.isActive(field, '')).toBe(false);
    expect(interpreter.isActive(field, null)).toBe(false);
  });

  it('проверяет вхождение кода в выбранные', () => {
    const predicate = interpreter.predicate(field, ['торговец']);
    expect(predicate('торговец')).toBe(true);
    expect(predicate('наёмник')).toBe(false);
    expect(interpreter.predicate(field, [])('торговец')).toBe(false);
  });

  it('подписывает чип подписями options с падением на код', () => {
    expect(interpreter.format(field, ['торговец', 'наёмник'])).toBe('Теги: Торговец, Наёмник');
    expect(interpreter.format(field, ['неизвестный'])).toBe('Теги: неизвестный');
    expect(interpreter.format(field, [])).toBe('Теги');
  });

  it('сравнение делегирует базовому интерпретатору', () => {
    expect(interpreter.compare(field, 'a', 'b')).toBeLessThan(0);
    expect(interpreter.compare(field, null, 'b')).toBeGreaterThan(0);
  });
});
