import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';
import { CHARACTER_APPEARANCE_PACKS } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PACKS';
import { CHARACTER_APPEARANCE_PALETTE } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PALETTE';

/**
 * Разбор и запасные значения внешности.
 *
 * Лист без выбора (старые персонажи и НПС) получает манекен с цветом из
 * палитры по id: у разных фигур цвета разные, но у одной — всегда тот же, и
 * редактор показывает ровно то, что на карте.
 */
export class CharacterAppearanceService {
  /** Разбирает значение с сервера или из черновика; негодное — null. */
  parse(value: unknown): CharacterAppearance | null {
    if (value === null || value === undefined || typeof value !== 'object') {
      return null;
    }
    const record = value as Record<string, unknown>;
    if (record.variant === 'pack') {
      const packCode = typeof record.packCode === 'string' ? record.packCode : '';
      if (packCode === '' || !this.hasPack(packCode)) {
        return null;
      }

      return { variant: 'pack', color: null, packCode };
    }
    if (record.variant !== 'mannequin') {
      return null;
    }
    const color = record.color;

    return typeof color === 'number' && Number.isInteger(color) && color >= 0 && color <= 0xffffff
      ? { variant: 'mannequin', color, packCode: null }
      : null;
  }

  /** Внешность листа: сохранённый выбор или запасной манекен по id. */
  resolve(value: unknown, seed: number): CharacterAppearance {
    return this.parse(value) ?? this.fallback(seed);
  }

  /** Запасной манекен: цвет из палитры выбирается по устойчивому числу листа. */
  fallback(seed: number): CharacterAppearance {
    const index = Math.abs(Math.trunc(seed)) % CHARACTER_APPEARANCE_PALETTE.length;

    return { variant: 'mannequin', color: CHARACTER_APPEARANCE_PALETTE[index], packCode: null };
  }

  /** Случайный манекен — кнопка «случайный цвет». */
  random(): CharacterAppearance {
    return { variant: 'mannequin', color: this.randomColor(), packCode: null };
  }

  /** Случайный цвет из палитры. */
  randomColor(): number {
    const index = Math.floor(Math.random() * CHARACTER_APPEARANCE_PALETTE.length);

    return CHARACTER_APPEARANCE_PALETTE[index];
  }

  /**
   * Устойчивое число листа из ключа черновика (`character:12`, `npc:7`).
   *
   * Нужно только для запасного цвета: новый черновик без id получает 0.
   */
  seedOfDraftKey(draftKey: string | null): number {
    if (draftKey === null) {
      return 0;
    }
    const at = draftKey.lastIndexOf(':');
    const id = at === -1 ? Number.NaN : Number(draftKey.slice(at + 1));

    return Number.isFinite(id) ? Math.trunc(id) : 0;
  }

  /** Равны ли два выбора: черновик сравнивается с сохранённым значением. */
  isSame(left: CharacterAppearance | null | undefined, right: CharacterAppearance | null | undefined): boolean {
    if (left === null || left === undefined || right === null || right === undefined) {
      return left === right;
    }

    return left.variant === right.variant && left.color === right.color && left.packCode === right.packCode;
  }

  /** Есть ли такой набор в каталоге: неизвестный код не должен ломать карту. */
  private hasPack(code: string): boolean {
    return CHARACTER_APPEARANCE_PACKS.some((pack) => pack.code === code);
  }
}
