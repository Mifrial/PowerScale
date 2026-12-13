import { describe, expect, it } from 'vitest';
import { mockFileViewUrls } from '@/modules/Core/File/Mock/mockFileViewUrls';
import { mockStandeePacks } from '@/modules/Roleplay/Standee/Mock/mockStandeePacks';

describe('мок-каталог моделек', () => {
  it('коды наборов уникальны и у каждого есть превью', () => {
    const codes = mockStandeePacks.map((pack) => pack.code);

    expect(codes.length).toBeGreaterThan(0);
    expect(new Set(codes).size).toBe(codes.length);
    for (const pack of mockStandeePacks.filter((entry) => entry.isListed)) {
      expect(pack.previewPublicId).not.toBeNull();
    }
  });

  it('у набора все пять видов с файлами и осмысленной геометрией', () => {
    for (const pack of mockStandeePacks) {
      expect(Object.keys(pack.views).sort()).toEqual(['back', 'back34', 'front', 'front34', 'side']);
      expect(pack.views.front?.publicId).toBe(pack.previewPublicId);
      expect(pack.geometry.designHeight).toBeGreaterThan(0);
      expect(pack.geometry.canvasHeight).toBeGreaterThan(pack.geometry.designHeight);
      expect(pack.geometry.anchorY).toBeLessThan(pack.geometry.canvasHeight);
      expect(pack.geometry.anchorX).toBeLessThan(pack.geometry.canvasWidth);
    }
  });

  it('кадры мока отдают настоящие картинки, а не заглушку файлового мока', () => {
    for (const pack of mockStandeePacks) {
      for (const frame of Object.values(pack.views)) {
        expect(frame).toBeDefined();
        if (frame === undefined || frame.publicId === null) continue;
        expect(mockFileViewUrls.get(frame.publicId)).not.toBeNull();
      }
    }
  });
});
