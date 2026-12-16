import type { CardImageMode } from '@/modules/Cards/Card/Enum/CardImageMode';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardImageTransform } from '@/modules/Cards/CardSet/Dto/CardImageTransform';
import { CardImageDisplayLimits } from '@/modules/Cards/CardSet/Constant/CardImageDisplayLimits';

/**
 * Нормализует и меняет параметры показа картинки карты.
 */
export class CardImageDisplayService {
  /**
   * Значения по умолчанию: полноразмерный режим без сдвига.
   */
  default(): CardImageDisplay {
    const identity = this.defaultTransform();

    return { mode: 'full', transforms: { full: { ...identity }, art: { ...identity } } };
  }

  /**
   * Приводит параметры к полной форме и безопасным границам.
   *
   * @param value Сырые или сохранённые параметры.
   */
  normalize(value?: CardImageDisplay | null): CardImageDisplay {
    const base = this.default();
    if (!value) return base;
    const mode: CardImageMode = value.mode === 'art' ? 'art' : 'full';

    return {
      mode,
      transforms: {
        full: this.normalizeTransform(value.transforms?.full, base.transforms.full),
        art: this.normalizeTransform(value.transforms?.art, base.transforms.art),
      },
    };
  }

  /**
   * Трансформация активного режима.
   *
   * @param display Параметры показа.
   * @param mode Режим.
   */
  getTransform(display: CardImageDisplay, mode: CardImageMode): CardImageTransform {
    return { ...this.normalize(display).transforms[mode] };
  }

  /**
   * Меняет активный режим, сохраняя трансформации обоих режимов.
   *
   * @param display Параметры показа.
   * @param mode Новый режим.
   */
  withMode(display: CardImageDisplay, mode: CardImageMode): CardImageDisplay {
    const normalized = this.normalize(display);

    return { ...normalized, mode };
  }

  /**
   * Заменяет трансформацию активного режима.
   *
   * @param display Параметры показа.
   * @param mode Режим.
   * @param transform Новая трансформация.
   */
  withTransform(display: CardImageDisplay, mode: CardImageMode, transform: CardImageTransform): CardImageDisplay {
    const normalized = this.normalize(display);
    normalized.transforms[mode] = this.clampTransform(transform);

    return normalized;
  }

  /**
   * Меняет масштаб активного режима и поджимает сдвиг.
   *
   * @param display Параметры показа.
   * @param mode Режим.
   * @param scale Новый масштаб.
   */
  withScale(display: CardImageDisplay, mode: CardImageMode, scale: number): CardImageDisplay {
    const normalized = this.normalize(display);
    normalized.transforms[mode] = this.applyScale(normalized.transforms[mode], scale);

    return normalized;
  }

  /**
   * Ограничивает масштаб и сдвиг так, чтобы картинка заполняла область без пустот.
   *
   * @param transform Трансформация.
   */
  clampTransform(transform: CardImageTransform): CardImageTransform {
    const scale = this.clampNumber(
      transform.scale,
      CardImageDisplayLimits.scaleMin,
      CardImageDisplayLimits.scaleMax,
      CardImageDisplayLimits.scaleMin,
    );
    const maxOffset = (scale - 1) / 2;

    return {
      scale,
      x: this.clampNumber(transform.x, -maxOffset, maxOffset, 0),
      y: this.clampNumber(transform.y, -maxOffset, maxOffset, 0),
    };
  }

  private defaultTransform(): CardImageTransform {
    return { scale: CardImageDisplayLimits.scaleMin, x: 0, y: 0 };
  }

  private normalizeTransform(raw: CardImageTransform | undefined, fallback: CardImageTransform): CardImageTransform {
    if (!raw) return { ...fallback };

    return this.clampTransform({
      scale: this.clampNumber(
        raw.scale,
        CardImageDisplayLimits.scaleMin,
        CardImageDisplayLimits.scaleMax,
        fallback.scale,
      ),
      x: this.clampNumber(raw.x, CardImageDisplayLimits.offsetMin, CardImageDisplayLimits.offsetMax, fallback.x),
      y: this.clampNumber(raw.y, CardImageDisplayLimits.offsetMin, CardImageDisplayLimits.offsetMax, fallback.y),
    });
  }

  private applyScale(transform: CardImageTransform, rawScale: number): CardImageTransform {
    const scale = this.clampNumber(
      rawScale,
      CardImageDisplayLimits.scaleMin,
      CardImageDisplayLimits.scaleMax,
      transform.scale,
    );
    const maxOffset = (scale - 1) / 2;

    return {
      scale,
      x: this.clampNumber(transform.x, -maxOffset, maxOffset, 0),
      y: this.clampNumber(transform.y, -maxOffset, maxOffset, 0),
    };
  }

  private clampNumber(value: number, min: number, max: number, fallback: number): number {
    if (typeof value !== 'number' || !Number.isFinite(value)) return fallback;

    return Math.min(max, Math.max(min, value));
  }
}
