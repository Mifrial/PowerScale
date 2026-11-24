import { describe, expect, it } from 'vitest';
import {
  declineOutcomeLabel,
  formatExhaustionCheckMessage,
  shouldSkipExhaustionCheck,
} from '@/modules/Roleplay/Game/Utils/exhaustionCheckMessage';

describe('formatExhaustionCheckMessage', () => {
  it('пишет исход роли и токен персонажа', () => {
    expect(formatExhaustionCheckMessage('Гаррик', -2, 'disabled', 'character:3')).toBe(
      '[[character:3,Гаррик]] не выдерживает истощение (РУ -2) — Обессилен.',
    );
    expect(formatExhaustionCheckMessage('Бородач', 1, 'clear', 'npc:2')).toBe(
      '[[npc:2,Бородач]] выдерживает истощение (РУ +1) — без Упадка сил.',
    );
    expect(formatExhaustionCheckMessage('Гаррик', -3, 'unconscious')).toContain('Потеря сознания');
  });

  it('подписывает роли упадка', () => {
    expect(declineOutcomeLabel('weakness')).toBe('Слабость');
    expect(declineOutcomeLabel('disabled')).toBe('Обессилен');
    expect(declineOutcomeLabel('unconscious')).toBe('Потеря сознания');
    expect(declineOutcomeLabel('clear')).toBe('без Упадка сил');
  });
});

describe('shouldSkipExhaustionCheck', () => {
  it('пропускает рост истощения в бессознательности, снижение — нет', () => {
    expect(shouldSkipExhaustionCheck(true, 'increase')).toBe(true);
    expect(shouldSkipExhaustionCheck(true, 'decrease')).toBe(false);
    expect(shouldSkipExhaustionCheck(false, 'increase')).toBe(false);
    expect(shouldSkipExhaustionCheck(false, 'decrease')).toBe(false);
  });
});
