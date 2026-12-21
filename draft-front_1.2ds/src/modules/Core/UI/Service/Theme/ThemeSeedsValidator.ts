import { CURRENT_SEED_SCHEMA_VERSION } from '@/modules/Core/UI/Constant/Theme/Schema/CURRENT_SEED_SCHEMA_VERSION';
import { SEED_KEYS } from '@/modules/Core/UI/Constant/Theme/Schema/SEED_KEYS';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;

/**
 * Проверяет форму seed без контраста: белый список ключей, версия схемы,
 * режим и hex-цвета обязательных и опциональных полей.
 */
export class ThemeSeedsValidator {
  /**
   * Возвращает seed канонической формы или бросает ThemeApiError(THEME_INVALID).
   */
  validate(value: unknown): ThemeSeeds {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
      throw new ThemeApiError('THEME_INVALID', 'seed: ожидается объект');
    }
    const seeds = value as Record<string, unknown>;
    for (const key of Object.keys(seeds)) {
      if (!SEED_KEYS.includes(key)) {
        throw new ThemeApiError('THEME_INVALID', `seed: лишний ключ «${key}»`);
      }
    }
    if (seeds.schemaVersion !== CURRENT_SEED_SCHEMA_VERSION) {
      throw new ThemeApiError(
        'THEME_INVALID',
        `seed.schemaVersion: поддерживается только ${CURRENT_SEED_SCHEMA_VERSION}`,
      );
    }
    if (seeds.mode !== 'light' && seeds.mode !== 'dark') {
      throw new ThemeApiError('THEME_INVALID', 'seed.mode: ожидается light или dark');
    }
    const primary = this.requireColor('primary', seeds.primary);
    const surface = this.requireColor('surface', seeds.surface);
    const secondary = this.optionalColor('secondary', seeds.secondary);
    const tint = this.optionalColor('tint', seeds.tint);

    return {
      schemaVersion: seeds.schemaVersion,
      mode: seeds.mode,
      primary,
      surface,
      ...(secondary === undefined ? {} : { secondary }),
      ...(tint === undefined ? {} : { tint }),
    };
  }

  private requireColor(field: string, value: unknown): string {
    if (value === undefined) {
      throw new ThemeApiError('THEME_INVALID', `seed.${field}: обязательное поле`);
    }

    return this.parseColor(field, value);
  }

  private optionalColor(field: string, value: unknown): string | undefined {
    if (value === undefined) {
      return undefined;
    }

    return this.parseColor(field, value);
  }

  private parseColor(field: string, value: unknown): string {
    if (typeof value !== 'string' || !HEX_COLOR.test(value)) {
      throw new ThemeApiError('THEME_INVALID', `seed.${field}: ожидается строка #RRGGBB`);
    }

    return value;
  }
}
