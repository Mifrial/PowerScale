import { NPC_TAG_PALETTE } from '@/modules/Roleplay/Game/Constant/Npc/NPC_TAG_PALETTE';

/** Подбор свободного оттенка и нормализация HEX для диалога цветов тегов НПС. */
export class GameNpcTagColorPaletteService {
  private readonly palette: readonly string[];

  constructor(palette: readonly string[] = NPC_TAG_PALETTE) {
    this.palette = palette.map((color) => color.toUpperCase());
  }

  /** Возвращает оттенок палитры, ещё не занятый тегами игры. */
  pickFreeColor(usedColors: readonly string[]): string {
    const used = new Set(usedColors.map((color) => color.toUpperCase()));
    const start = Math.floor(Math.random() * this.palette.length);

    for (let step = 0; step < this.palette.length; step++) {
      const candidate = this.palette[(start + step) % this.palette.length];
      if (!used.has(candidate)) return candidate;
    }

    return this.pickRandomHex(used);
  }

  /** Приводит значение к `#RRGGBB`; некорректный ввод возвращает null. */
  normalizeColor(value: string): string | null {
    const normalized = value.trim().toUpperCase();

    return /^#[0-9A-F]{6}$/.test(normalized) ? normalized : null;
  }

  private pickRandomHex(used: ReadonlySet<string>): string {
    for (let attempt = 0; attempt < 32; attempt++) {
      const candidate = `#${Math.floor(Math.random() * 0x1000000)
        .toString(16)
        .padStart(6, '0')
        .toUpperCase()}`;
      if (!used.has(candidate)) return candidate;
    }

    return this.palette[0];
  }
}
