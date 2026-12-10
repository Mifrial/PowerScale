import type { Texture } from 'pixi.js';
import { getFileApi } from '@/modules/Core/File/init';
import { SceneImageLoader } from '@/modules/Roleplay/Scene/Service/SceneImageLoader';

/**
 * Кэш текстур подложек и декора по `publicId`.
 *
 * Отсутствующая или битая текстура кэшируется как `null`, чтобы не грузить
 * её повторно на каждый кадр.
 */
export class SceneTextureCache {
  private readonly textures = new Map<string, Texture | null>();

  private readonly loader = new SceneImageLoader();

  /** Догружает отсутствующие текстуры. */
  async load(publicIds: string[]): Promise<void> {
    const missing = publicIds.filter((publicId) => !this.textures.has(publicId));
    await Promise.all(
      missing.map(async (publicId) => {
        try {
          this.textures.set(publicId, await this.loader.load(getFileApi().getViewUrl(publicId)));
        } catch {
          this.textures.set(publicId, null);
        }
      }),
    );
  }

  /** Текстура по внешнему id или null. */
  get(publicId: string | null): Texture | null {
    return publicId === null ? null : (this.textures.get(publicId) ?? null);
  }

  /** Освобождает текстуры. */
  destroy(): void {
    this.textures.forEach((texture) => texture?.destroy(true));
    this.textures.clear();
  }
}
