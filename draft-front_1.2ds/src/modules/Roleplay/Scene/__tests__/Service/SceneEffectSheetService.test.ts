import { describe, expect, it } from 'vitest';
import { SceneEffectSheetService } from '@/modules/Roleplay/Scene/Service/SceneEffectSheetService';

/** Математика проигрывания листа: кадр по времени, якорь по pivot, длительность. */
describe('SceneEffectSheetService', () => {
  const service = new SceneEffectSheetService();

  describe('frameIndex', () => {
    it('берёт кадр по времени и не выходит за лист', () => {
      expect(service.frameIndex(0, 30, 91)).toBe(0);
      expect(service.frameIndex(0.1, 30, 91)).toBe(3);
      // Хвост листа упирается в последний кадр, а не мигает в первый.
      expect(service.frameIndex(10, 30, 91)).toBe(90);
    });

    it('отрицательное время и пустой лист дают первый кадр', () => {
      expect(service.frameIndex(-1, 30, 91)).toBe(0);
      expect(service.frameIndex(1, 30, 0)).toBe(0);
      expect(service.frameIndex(1, 0, 91)).toBe(0);
    });
  });

  describe('scaleFor', () => {
    it('на общем плане большой карты поднимает эффект до читаемого размера', () => {
      // 1.5 × 264 × 0.09 ≈ 36 px — это не видно; пол требует 150 px.
      const scale = service.scaleFor({ scale: 1.5 }, 264, 0.09, 700);

      expect(scale * 264 * 0.09).toBeCloseTo(150);
    });

    it('на крупном плане придерживает эффект долей высоты холста', () => {
      // 1.5 × 264 × 1.6 ≈ 634 px при холсте 700 — больше 0.75 × 700.
      const scale = service.scaleFor({ scale: 1.5 }, 264, 1.6, 700);

      expect(scale * 264 * 1.6).toBeCloseTo(700 * 0.75);
    });

    it('в рабочем диапазоне оставляет масштаб из данных', () => {
      expect(service.scaleFor({ scale: 1.5 }, 264, 0.5, 700)).toBeCloseTo(1.5);
    });

    it('вырожденные размеры не делят на ноль', () => {
      expect(Number.isFinite(service.scaleFor({ scale: 1.5 }, 0, 0, 0))).toBe(true);
    });
  });

  describe('coneScale', () => {
    it('растягивает конусный лист под длину области', () => {
      expect(service.coneScale({ scale: 1 }, 124, 192)).toBeCloseTo(192 / 124);
      expect(service.coneScale({ scale: 0.5 }, 124, 192)).toBeCloseTo(96 / 124);
    });

    it('вырожденные размеры не делят на ноль', () => {
      expect(service.coneScale({}, 0, 100)).toBe(100);
      expect(service.coneScale({}, 124, -5)).toBe(0);
    });
  });

  describe('anchor', () => {
    it('ставит pivot листа в точку привязки спрайта', () => {
      const anchor = service.anchor(120, 228, 240, 264);

      expect(anchor.x).toBeCloseTo(0.5);
      expect(anchor.y).toBeCloseTo(228 / 264);
    });

    it('вырожденный кадр не делит на ноль', () => {
      expect(service.anchor(10, 10, 0, 0)).toEqual({ x: 0.5, y: 1 });
    });
  });
});
