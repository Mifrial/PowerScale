import type { Texture } from 'pixi.js';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import type { SceneStandeeSector } from '@/modules/Roleplay/Scene/Dto/SceneStandeeSector';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import { SCENE_STANDEE_PACKS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_PACKS';
import { SCENE_STANDEE_SECTORS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_SECTORS';
import { SceneImageLoader } from '@/modules/Roleplay/Scene/Service/SceneImageLoader';

/** Кадр набора, готовый к отрисовке. */
export interface SceneStandeeFrame {
  texture: Texture;
  mirrored: boolean;
}

/**
 * Кэш кадров наборов стендалок и выбор кадра по `facing`.
 *
 * Текстуры грузятся пачкой на появление новых наборов в сцене; отсутствующий
 * кадр — `null`, и актор рисуется процедурным манекеном, а не пропадает.
 */
export class SceneStandeeService {
  private readonly loader = new SceneImageLoader();

  private readonly textures = new Map<string, Texture | null>();

  private readonly pending = new Map<string, Promise<void>>();

  /**
   * Догружает кадры нужных наборов.
   *
   * @returns true, если появились новые текстуры и сцену надо перерисовать.
   */
  async load(packCodes: readonly (string | null | undefined)[]): Promise<boolean> {
    const keys: string[] = [];
    const wanted = new Map<string, SceneStandeeView>();
    for (const code of packCodes) {
      const pack = code === null || code === undefined ? null : (SCENE_STANDEE_PACKS[code] ?? null);
      if (pack === null) continue;
      for (const view of Object.keys(pack.views) as SceneStandeeView[]) {
        const key = this.key(pack.code, view);
        if (wanted.has(key)) continue;
        wanted.set(key, view);
        if (!this.textures.has(key) && !this.pending.has(key)) {
          keys.push(key);
        }
      }
    }
    if (keys.length === 0) {
      return false;
    }

    await Promise.all(keys.map((key) => this.loadOne(key, wanted.get(key) as SceneStandeeView)));

    return true;
  }

  /** Кадр для внешности и взгляда; null — набора нет или он ещё грузится. */
  frameOf(appearance: SceneActorAppearance | undefined, facing: number): SceneStandeeFrame | null {
    if (appearance === undefined || appearance.variant !== 'pack' || appearance.packCode === null) {
      return null;
    }
    const pack = SCENE_STANDEE_PACKS[appearance.packCode] ?? null;
    if (pack === null) {
      return null;
    }
    const sector = SCENE_STANDEE_SECTORS[this.sectorOf(facing)];
    const texture = this.textures.get(this.key(pack.code, sector.view)) ?? null;

    return texture === null ? null : { texture, mirrored: sector.mirrored };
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

  private key(code: string, view: string): string {
    return `${code}:${view}`;
  }

  private async loadOne(key: string, view: SceneStandeeView): Promise<void> {
    const code = key.slice(0, key.indexOf(':'));
    const pack = SCENE_STANDEE_PACKS[code];
    if (pack === undefined) {
      return;
    }
    const job = this.loader
      .load(pack.views[view])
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
