import { describe, expect, it } from 'vitest';
import {
  formatDotPeriod,
  formatDotTickCountdown,
  formatDotTickShort,
  formatTurnCount,
} from '@/modules/Roleplay/Game/Utils/dotTickLabel';

describe('dotTickLabel', () => {
  it('склоняет ходы', () => {
    expect(formatTurnCount(1)).toBe('1 ход');
    expect(formatTurnCount(2)).toBe('2 хода');
    expect(formatTurnCount(5)).toBe('5 ходов');
    expect(formatTurnCount(11)).toBe('11 ходов');
    expect(formatTurnCount(21)).toBe('21 ход');
  });

  it('показывает обратный отсчёт до тика', () => {
    expect(formatDotTickCountdown(0)).toBe('в конце этого хода');
    expect(formatDotTickCountdown(2)).toBe('через 2 хода');
    expect(formatDotTickCountdown(-1)).toBe('в конце этого хода');
  });

  it('подписывает период тика', () => {
    expect(formatDotPeriod(1)).toBe('каждый ход');
    expect(formatDotPeriod(3)).toBe('каждые 3 хода');
    expect(formatDotPeriod(0)).toBe('каждый ход');
  });

  it('даёт короткую подпись для чипа', () => {
    expect(formatDotTickShort(0)).toBe('тик в конце хода');
    expect(formatDotTickShort(1)).toBe('тик через 1 ход');
    expect(formatDotTickShort(3)).toBe('тик через 3 хода');
  });
});
