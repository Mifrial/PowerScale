import { UI_COLOR_PALETTE } from '@/modules/Core/UI/Constant/Color/UI_COLOR_PALETTE';

/** Нормализация HEX и подбор свободного оттенка для поля выбора цвета. */
export class ColorPaletteService {
  private readonly palette: readonly string[];

  constructor(palette: readonly string[] = UI_COLOR_PALETTE) {
    this.palette = palette.map((color) => color.toUpperCase());
  }

  /** Приводит значение к `#RRGGBB`; некорректный ввод возвращает null. */
  normalizeColor(value: string): string | null {
    const normalized = value.trim().toUpperCase();

    return /^#[0-9A-F]{6}$/.test(normalized) ? normalized : null;
  }

  /** Возвращает оттенок палитры, ещё не занятый соседними полями. */
  pickFreeColor(usedColors: readonly string[]): string {
    const used = new Set(usedColors.map((color) => color.toUpperCase()));
    const start = Math.floor(Math.random() * this.palette.length);

    for (let step = 0; step < this.palette.length; step += 1) {
      const candidate = this.palette[(start + step) % this.palette.length];
      if (!used.has(candidate)) return candidate;
    }

    return this.pickRandomHex(used);
  }

  private pickRandomHex(used: ReadonlySet<string>): string {
    for (let attempt = 0; attempt < 32; attempt += 1) {
      const candidate = `#${Math.floor(Math.random() * 0x1000000)
        .toString(16)
        .padStart(6, '0')
        .toUpperCase()}`;
      if (!used.has(candidate)) return candidate;
    }

    return this.palette[0];
  }
}
