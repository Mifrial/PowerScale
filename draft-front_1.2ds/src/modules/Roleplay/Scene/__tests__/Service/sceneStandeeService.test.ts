import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Texture } from 'pixi.js';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';
import type { ISceneStandeeCatalog } from '@/modules/Roleplay/Scene/Interface/ISceneStandeeCatalog';
import { SceneImageLoader } from '@/modules/Roleplay/Scene/Service/SceneImageLoader';
import { SceneStandeeService } from '@/modules/Roleplay/Scene/Service/SceneStandeeService';

const appearance = (packCode: string | null): SceneActorAppearance => ({
  variant: packCode === null ? 'mannequin' : 'pack',
  color: packCode === null ? 0x123456 : null,
  packCode,
});

const geometry: SceneStandeeGeometry = {
  canvasWidth: 208,
  canvasHeight: 200,
  anchorX: 104,
  anchorY: 192,
  designHeight: 180,
  offsetX: 0,
  offsetY: 0,
  scale: 1,
};

/** Набор с пятью видами и заданным публичным id переднего кадра. */
const packOf = (frontPublicId = 'front-id'): SceneStandeePack => ({
  code: 'dragonborn',
  revision: 'rev-1',
  geometry: { ...geometry },
  views: {
    front: { publicId: frontPublicId },
    front34: { publicId: 'front34-id' },
    side: { publicId: 'side-id' },
    back34: { publicId: 'back34-id' },
    back: { publicId: 'back-id' },
  },
});

const catalogOf = (
  pack: SceneStandeePack,
  prepare = vi.fn(async (): Promise<void> => undefined),
): ISceneStandeeCatalog => ({
  pack: (code) => (code === pack.code ? pack : null),
  prepare,
});

function textureStub(): Texture {
  return {
    source: { style: { update: (): void => undefined }, autoGenerateMipmaps: false },
  } as unknown as Texture;
}

describe('SceneStandeeService', () => {
  const service = new SceneStandeeService();

  afterEach(() => {
    vi.restoreAllMocks();
  });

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
    expect(views.map((sector) => sector.mirrorView)).toEqual([
      null,
      'front34Mirror',
      null,
      null,
      'sideMirror',
      'back34Mirror',
      null,
      null,
    ]);
    expect(views.filter((sector) => sector.mirrored)).toHaveLength(3);
  });

  it('берёт отдельный кадр зеркального сектора без отражения', () => {
    const pack = packOf();
    pack.views.front34Mirror = { publicId: 'front34-mirror-id' };
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);
    (loaded as unknown as { textures: Map<string, unknown> }).textures.set(
      'dragonborn:front34Mirror:front34-mirror-id',
      textureStub(),
    );

    const frame = loaded.frameOf(appearance('dragonborn'), 45);

    expect(frame?.mirrored).toBe(false);
    expect(frame?.publicId).toBe('front34-mirror-id');
    expect(frame?.texture).not.toBeNull();
  });

  it('без отдельного кадра зеркалит базовый вид', () => {
    const pack = packOf();
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);
    (loaded as unknown as { textures: Map<string, unknown> }).textures.set(
      'dragonborn:front34:front34-id',
      textureStub(),
    );

    const frame = loaded.frameOf(appearance('dragonborn'), 45);

    expect(frame?.mirrored).toBe(true);
    expect(frame?.publicId).toBe('front34-id');
  });

  it('отдаёт геометрию и сдвиг кадра вместе с текстурой', () => {
    const texture = textureStub();
    const pack = packOf();
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);
    (loaded as unknown as { textures: Map<string, unknown> }).textures.set('dragonborn:front:front-id', texture);

    const frame = loaded.frameOf(appearance('dragonborn'), 90);

    expect(frame?.texture).toBe(texture);
    expect(frame?.geometry.designHeight).toBe(180);
    expect(frame?.geometry.anchorY).toBe(192);
    expect(frame?.offsetX).toBe(0);
    expect(frame?.offsetY).toBe(0);
    expect(frame?.scale).toBe(1);
    expect(frame?.publicId).toBe('front-id');
    expect(frame?.revision).toBe('rev-1');
  });

  it('берёт поправку вида, иначе — сдвиг набора', () => {
    const pack = packOf();
    pack.geometry.offsetX = 2;
    pack.geometry.offsetY = -1;
    pack.geometry.scale = 1.1;
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);
    (loaded as unknown as { textures: Map<string, unknown> }).textures.set('dragonborn:front:front-id', textureStub());
    const frame = loaded.frameOf(appearance('dragonborn'), 90);

    expect(frame?.offsetX).toBe(2);
    expect(frame?.offsetY).toBe(-1);
    expect(frame?.scale).toBe(1.1);

    pack.views.front = { publicId: 'front-id', offsetX: 5, offsetY: -3, scale: 1.2 };
    const overridden = loaded.frameOf(appearance('dragonborn'), 90);

    expect(overridden?.offsetX).toBe(5);
    expect(overridden?.offsetY).toBe(-3);
    expect(overridden?.scale).toBe(1.2);
  });

  it('без загруженных кадров не отдаёт фигуру набора', () => {
    const loaded = new SceneStandeeService(catalogOf(packOf()));

    expect(loaded.frameOf(appearance('dragonborn'), 0)).toBeNull();
  });

  it('игнорирует неизвестный набор и манекен', () => {
    const loaded = new SceneStandeeService(catalogOf(packOf()));

    expect(loaded.frameOf(appearance('unknown'), 0)).toBeNull();
    expect(loaded.frameOf(appearance(null), 0)).toBeNull();
    expect(loaded.frameOf(undefined, 0)).toBeNull();
  });

  it('догружает каталог и грузит кадры по публичным id', async () => {
    const prepare = vi.fn(async (): Promise<void> => undefined);
    const pack = packOf();
    const load = vi.spyOn(SceneImageLoader.prototype, 'load').mockResolvedValue(textureStub());
    const loaded = new SceneStandeeService(catalogOf(pack, prepare), (publicId) => `/file/${publicId}`);

    const changed = await loaded.load(['dragonborn']);

    expect(changed).toBe(true);
    expect(prepare).toHaveBeenCalledTimes(1);
    expect(load).toHaveBeenCalledWith('/file/front-id');
    expect(load).toHaveBeenCalledTimes(5);
    expect(loaded.frameOf(appearance('dragonborn'), 90)).not.toBeNull();
  });

  it('догружает опциональные кадры зеркальных секторов', async () => {
    const pack = packOf();
    pack.views.front34Mirror = { publicId: 'front34-mirror-id' };
    const load = vi.spyOn(SceneImageLoader.prototype, 'load').mockResolvedValue(textureStub());
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);

    await loaded.load(['dragonborn']);

    expect(load).toHaveBeenCalledTimes(6);
    expect(load).toHaveBeenCalledWith('/file/front34-mirror-id');
    expect(loaded.frameOf(appearance('dragonborn'), 45)?.mirrored).toBe(false);
  });

  it('не перезагружает кадр с тем же публичным id и перезагружает после замены', async () => {
    const pack = packOf();
    const load = vi.spyOn(SceneImageLoader.prototype, 'load').mockResolvedValue(textureStub());
    const loaded = new SceneStandeeService(catalogOf(pack), (publicId) => `/file/${publicId}`);

    await loaded.load(['dragonborn']);
    expect(load).toHaveBeenCalledTimes(5);

    await loaded.load(['dragonborn']);
    expect(load).toHaveBeenCalledTimes(5);

    pack.views.front = { publicId: 'front-id-2' };
    await loaded.load(['dragonborn']);
    expect(load).toHaveBeenCalledTimes(6);
    expect(load).toHaveBeenLastCalledWith('/file/front-id-2');
  });
});
