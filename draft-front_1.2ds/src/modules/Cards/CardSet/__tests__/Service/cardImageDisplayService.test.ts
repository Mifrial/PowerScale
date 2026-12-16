import { describe, expect, it } from 'vitest';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import { CardImageDisplayService } from '@/modules/Cards/CardSet/Service/CardImageDisplayService';

describe('CardImageDisplayService', () => {
  const service = new CardImageDisplayService();

  it('возвращает полноразмерный режим без сдвига по умолчанию', () => {
    expect(service.default()).toEqual({
      mode: 'full',
      transforms: {
        full: { scale: 1, x: 0, y: 0 },
        art: { scale: 1, x: 0, y: 0 },
      },
    });
    expect(service.normalize(undefined)).toEqual(service.default());
  });

  it('нормализует режим и зажимает масштаб и сдвиг в границы', () => {
    const raw = {
      mode: 'art',
      transforms: {
        full: { scale: 10, x: 3, y: -3 },
        art: { scale: 2, x: 0.2, y: -0.1 },
      },
    } as CardImageDisplay;
    const normalized = service.normalize(raw);
    expect(normalized.mode).toBe('art');
    expect(normalized.transforms.full).toEqual({ scale: 4, x: 1.5, y: -1.5 });
    expect(normalized.transforms.art).toEqual({ scale: 2, x: 0.2, y: -0.1 });
  });

  it('меняет режим, трансформацию и масштаб, сохраняя второй режим', () => {
    const base: CardImageDisplay = {
      mode: 'full',
      transforms: {
        full: { scale: 1.5, x: 0.1, y: 0.05 },
        art: { scale: 2, x: 0, y: 0 },
      },
    };
    const art = service.withMode(base, 'art');
    expect(art.mode).toBe('art');
    expect(art.transforms.full).toEqual(base.transforms.full);

    const moved = service.withTransform(art, 'art', { scale: 3, x: 0.5, y: -0.5 });
    expect(moved.transforms.art).toEqual({ scale: 3, x: 0.5, y: -0.5 });
    expect(moved.transforms.full).toEqual(base.transforms.full);

    const shrunk = service.withScale(base, 'full', 1);
    expect(shrunk.transforms.full).toEqual({ scale: 1, x: 0, y: 0 });
  });

  it('clampTransform ограничивает сдвиг по текущему масштабу', () => {
    expect(service.clampTransform({ scale: 1.5, x: 0.4, y: -0.4 })).toEqual({ scale: 1.5, x: 0.25, y: -0.25 });
  });
});
