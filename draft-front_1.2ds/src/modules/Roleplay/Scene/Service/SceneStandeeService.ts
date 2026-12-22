import type { Texture } from 'pixi.js';
import { getFileApi } from '@/modules/Core/File/init';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import type { SceneStandeeFrame } from '@/modules/Roleplay/Scene/Dto/SceneStandeeFrame';
import type { SceneStandeeFrameSelection } from '@/modules/Roleplay/Scene/Dto/SceneStandeeFrameSelection';
import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';
import type { SceneStandeeSector } from '@/modules/Roleplay/Scene/Dto/SceneStandeeSector';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import type { ISceneStandeeCatalog } from '@/modules/Roleplay/Scene/Interface/ISceneStandeeCatalog';
import { SCENE_STANDEE_SECTORS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_SECTORS';
import { sceneStandeeCatalog } from '@/modules/Roleplay/Scene/Service/Instance/sceneStandeeCatalog';
import { SceneImageLoader } from '@/modules/Roleplay/Scene/Service/SceneImageLoader';

/**
 * Кэш кадров наборов стендалок и выбор кадра по `facing`.
 *
 * Каталог приходит из прикладного модуля через реестр; текстуры грузятся
 * пачкой на появление новых наборов в сцене. Отсутствующий кадр — `null`, и
 * актор рисуется процедурным манекеном, а не пропадает.
 */
export class SceneStandeeService {
  private readonly loader = new SceneImageLoader();

  private readonly textures = new Map<string, Texture | null>();

  private readonly pending = new Map<string, Promise<void>>();

  /**
   * Создаёт сервис.
   *
   * @param catalog Источник каталога; null — взять зарегистрированный реестром.
   * @param urlOf Адрес файла кадра по публичному id; по умолчанию — файловое API.
   */
  constructor(
    private readonly catalog: ISceneStandeeCatalog | null = null,
    private readonly urlOf: (publicId: string) => string = (publicId) => getFileApi().getViewUrl(publicId),
  ) {}

  /**
   * Догружает кадры нужных наборов.
   *
   * @returns true, если появились новые текстуры и сцену надо перерисовать.
   */
  async load(packCodes: readonly (string | null | undefined)[]): Promise<boolean> {
    const catalog = this.catalogOf();
    await catalog.prepare();

    const keys: string[] = [];
    const wanted = new Map<string, string>();
    for (const code of packCodes) {
      const pack = code === null || code === undefined ? null : catalog.pack(code);
      if (pack === null) continue;
      for (const view of Object.keys(pack.views) as SceneStandeeView[]) {
        const source = pack.views[view];
        if (source === undefined) continue;
        const key = this.key(pack.code, view, source.publicId);
        if (wanted.has(key)) continue;
        wanted.set(key, this.urlOf(source.publicId));
        if (!this.textures.has(key) && !this.pending.has(key)) {
          keys.push(key);
        }
      }
    }
    if (keys.length === 0) {
      return false;
    }

    await Promise.all(keys.map((key) => this.loadOne(key, wanted.get(key) ?? null)));

    return true;
  }

  /** Кадр для внешности и взгляда; null — набора нет или он ещё грузится. */
  frameOf(appearance: SceneActorAppearance | undefined, facing: number): SceneStandeeFrame | null {
    if (appearance === undefined || appearance.variant !== 'pack' || appearance.packCode === null) {
      return null;
    }
    const pack = this.catalogOf().pack(appearance.packCode);
    if (pack === null) {
      return null;
    }
    const sector = SCENE_STANDEE_SECTORS[this.sectorOf(facing)];
    const selected = this.selectFrame(pack, sector);
    if (selected === null) {
      return null;
    }
    const { view, source, mirrored } = selected;
    const texture = this.textures.get(this.key(pack.code, view, source.publicId)) ?? null;

    return texture === null
      ? null
      : {
          texture,
          mirrored,
          geometry: pack.geometry,
          offsetX: source.offsetX ?? pack.geometry.offsetX,
          offsetY: source.offsetY ?? pack.geometry.offsetY,
          scale: source.scale ?? pack.geometry.scale,
          publicId: source.publicId,
          revision: pack.revision,
        };
  }

  /** Сектор взгляда 0–7; вход нормализуется, в том числе для отрицательных углов. */
  sectorOf(facing: number): number {
    if (!Number.isFinite(facing)) {
      return 0;
    }
    const normalized = ((facing % 360) + 360) % 360;

    return Math.round(normalized / 45) % 8;
  }

  /** Сектор по индексу — для таблиц и тестов. */
  sectorAt(index: number): SceneStandeeSector {
    return SCENE_STANDEE_SECTORS[index];
  }

  /** Освобождает текстуры. */
  destroy(): void {
    this.textures.forEach((texture) => texture?.destroy(true));
    this.textures.clear();
    this.pending.clear();
  }

  /** Выбирает отдельный кадр зеркального сектора, иначе базовый с отражением. */
  private selectFrame(pack: SceneStandeePack, sector: SceneStandeeSector): SceneStandeeFrameSelection | null {
    const mirrorView = sector.mirrorView;
    const mirrorSource = mirrorView === null ? undefined : pack.views[mirrorView];
    const mirrorTexture =
      mirrorSource === undefined || mirrorView === null
        ? null
        : (this.textures.get(this.key(pack.code, mirrorView, mirrorSource.publicId)) ?? null);
    if (mirrorSource !== undefined && mirrorView !== null && mirrorTexture !== null) {
      return { view: mirrorView, source: mirrorSource, mirrored: false };
    }
    const source = pack.views[sector.view];

    return source === undefined ? null : { view: sector.view, source, mirrored: sector.mirrored };
  }

  /** Источник каталога: явно переданный или зарегистрированный сборкой. */
  private catalogOf(): ISceneStandeeCatalog {
    return this.catalog ?? sceneStandeeCatalog.get();
  }

  private key(code: string, view: string, publicId: string): string {
    return `${code}:${view}:${publicId}`;
  }

  private async loadOne(key: string, src: string | null): Promise<void> {
    if (src === null) {
      return;
    }
    const job = this.loader
      .load(src)
      .then((texture) => {
        // Кадр 208 px сжимается до ~90 px: без мип-уровней при отдалении он рябит.
        texture.source.style.addressMode = 'clamp-to-edge';
        texture.source.style.mipmapFilter = 'linear';
        texture.source.style.maxAnisotropy = 4;
        texture.source.style.update();
        texture.source.autoGenerateMipmaps = true;
        this.textures.set(key, texture);
      })
      .catch(() => {
        this.textures.set(key, null);
      })
      .finally(() => {
        this.pending.delete(key);
      });
    this.pending.set(key, job);
    await job;
  }
}
