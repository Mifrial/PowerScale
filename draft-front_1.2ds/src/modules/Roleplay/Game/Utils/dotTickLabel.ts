const TURN_FORMS: [string, string, string] = ['ход', 'хода', 'ходов'];

/** «N ход/хода/ходов» с русским склонением. */
export function formatTurnCount(value: number): string {
  const count = Math.max(0, Math.trunc(value));
  const mod10 = count % 10;
  const mod100 = count % 100;
  const form =
    mod10 === 1 && mod100 !== 11
      ? TURN_FORMS[0]
      : mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)
        ? TURN_FORMS[1]
        : TURN_FORMS[2];

  return `${count} ${form}`;
}

/** «в конце этого хода» или «через N ходов» — до ближайшего тика. */
export function formatDotTickCountdown(turns: number): string {
  return Math.max(0, Math.trunc(turns)) === 0 ? 'в конце этого хода' : `через ${formatTurnCount(turns)}`;
}

/** Период DOT: «каждый ход» или «каждые N ходов». */
export function formatDotPeriod(period: number): string {
  const value = Math.max(1, Math.trunc(period));

  return value === 1 ? 'каждый ход' : `каждые ${formatTurnCount(value)}`;
}

/** Короткая подпись для чипа состояния: «тик через 2 хода». */
export function formatDotTickShort(turns: number): string {
  return Math.max(0, Math.trunc(turns)) === 0 ? 'тик в конце хода' : `тик через ${formatTurnCount(turns)}`;
}
