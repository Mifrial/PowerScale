import { describe, expect, it } from 'vitest';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';

const appearance = (packCode: string | null): SceneActorAppearance => ({
  variant: packCode === null ? 'mannequin' : 'pack',
  color: packCode === null ? 0x123456 : null,
  packCode,
});

describe('SceneStandeeService', () => {
  const service = new SceneStandeeService();

  it.each([
    [0, 0],
    [45, 1],
    [90, 2],
    [135, 3],
    [180, 4],
    [225, 5],
    [270, 6],
    [315, 7],
  ])('сектор взгляда %i° → %i', (facing, sector) => {
    expect(service.sectorOf(facing)).toBe(sector);
  });

  it('округляет угол к ближайшему сектору и нормализует диапазон', () => {
    expect(service.sectorOf(67)).toBe(1);
    expect(service.sectorOf(68)).toBe(2);
    expect(service.sectorOf(-90)).toBe(6);
    expect(service.sectorOf(360)).toBe(0);
    expect(service.sectorOf(720 + 45)).toBe(1);
  });

  it('не падает на нечисловом угле', () => {
    expect(service.sectorOf(Number.NaN)).toBe(0);
  });

  it('раскладывает пять видов на восемь секторов зеркалом', () => {
    const views = [0, 45, 90, 135, 180, 225, 270, 315].map((facing) => service.sectorAt(service.sectorOf(facing)));

    expect(views.map((sector) => sector.view)).toEqual([
      'side',
      'front34',
      'front',
      'front34',
      'side',
      'back34',
      'back',
      'back34',
    ]);
    expect(views.filter((sector) => sector.mirrored)).toHaveLength(3);
  });

  it('без загруженных кадров не отдаёт фигуру набора', () => {
    expect(service.frameOf(appearance('dragonborn'), 0)).toBeNull();
  });

  it('игнорирует неизвестный набор и манекен', () => {
    expect(service.frameOf(appearance('unknown'), 0)).toBeNull();
    expect(service.frameOf(appearance(null), 0)).toBeNull();
    expect(service.frameOf(undefined, 0)).toBeNull();
  });
});
