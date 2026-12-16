import { Rectangle, Texture, TextureSource } from 'pixi.js';
import type { SceneEffectSheet } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheet';
import type { SceneEffectSheetTextures } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheetTextures';
import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import type { SceneFxMode } from '@/modules/Roleplay/Scene/Enum/SceneFxMode';
import {
  SCENE_FX_ACTOR,
  SCENE_FX_DEFAULT_MODE,
  SCENE_FX_MODES,
  SCENE_FX_SCREEN,
  SCENE_FX_SHEETS,
} from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Загрузка запечённых листов эффектов и математика их проигрывания.
 *
 * Лист грузим один раз на пару «эффект + фильтрация»: режимы отличаются
 * только `scaleMode` источника, а он живёт на источнике, общем для всех
 * кадров. Картинку и кадры кэшируем, чтобы повторный удар не ждал сеть.
 */
export class SceneEffectSheetService {
  private readonly cache = new Map<string, Promise<SceneEffectSheetTextures>>();

  /** Загруженный лист; повторный вызов возвращает тот же промис. */
  load(id: SceneEffectSheetId, mode: SceneFxMode = SCENE_FX_DEFAULT_MODE): Promise<SceneEffectSheetTextures> {
    const loadEntry = SCENE_FX_SHEETS[id];
    const spec = SCENE_FX_MODES[mode];
    const cacheKey = `${id}:${spec.filter}`;
    const cached = this.cache.get(cacheKey);
    if (cached !== undefined) {
      return cached;
    }

    const pending = loadEntry().then((entry) => this.read(entry.image, entry.sheet, spec.filter));
    this.cache.set(cacheKey, pending);
    // Неудачную загрузку не кэшируем: следующий заказ должен попробовать снова.
    pending.catch(() => this.cache.delete(cacheKey));

    return pending;
  }

  /**
   * Кадр, видимый на `elapsed` секундах.
   *
   * Лист не зациклен: за последним кадром остаётся последний, поэтому
   * эффект не мигает на хвосте, пока узел не снимут по времени.
   */
  frameIndex(elapsed: number, fps: number, count: number): number {
    if (count <= 0 || fps <= 0 || !Number.isFinite(elapsed)) {
      return 0;
    }

    return Math.min(count - 1, Math.max(0, Math.floor(elapsed * fps)));
  }

  /**
   * Масштаб узла под текущую камеру.
   *
   * `cue.scale` — множитель листа, а не экранный размер: на экране он
   * превращается в `множитель × высота кадра × зум`. Мелкий эффект поднимаем
   * до читаемого, крупный придерживаем долей высоты холста.
   *
   * @param cue Множитель и режим из заказа сцены.
   * @param frameHeight Высота кадра листа в art-пикселях.
   * @param zoom Экранных пикселей на единицу поля.
   * @param canvasHeight Высота холста сцены, px.
   *
   * @returns Итоговый масштаб спрайтов узла.
   */
  scaleFor(
    cue: { mode?: SceneFxMode; scale?: number },
    frameHeight: number,
    zoom: number,
    canvasHeight: number,
  ): number {
    const mode = SCENE_FX_MODES[cue.mode ?? SCENE_FX_DEFAULT_MODE];
    const multiplier = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;
    const base = mode.scale * multiplier;
    const safeZoom = Math.max(0.001, zoom);
    const frame = Math.max(1, frameHeight);
    const height = base * frame * safeZoom;
    const maxHeight = canvasHeight > 0 ? canvasHeight * SCENE_FX_SCREEN.maxHeightRatio : Number.POSITIVE_INFINITY;
    const bounded = Math.min(
      Math.max(height, SCENE_FX_SCREEN.minHeightPx),
      Math.max(SCENE_FX_SCREEN.minHeightPx, maxHeight),
    );

    return bounded / (frame * safeZoom);
  }

  /** Якорь спрайта по pivot листа: pivot — точка на земле, а не центр кадра. */
  anchor(pivotX: number, pivotY: number, frameWidth: number, frameHeight: number): { x: number; y: number } {
    return {
      x: frameWidth > 0 ? pivotX / frameWidth : 0.5,
      y: frameHeight > 0 ? pivotY / frameHeight : 1,
    };
  }

  /**
   * Масштаб направленной связки: лист ровно перекрывает расстояние между целями.
   *
   * У связки точка удара в pivot, а рисунок идёт влево на `pivotX` art-пикселей.
   * Экранный минимум здесь не применяется: дуга должна соединять две фигуры, а
   * не висеть над целью в читаемом размере.
   *
   * @param cue Множитель правила.
   * @param pivotX Длина натуральной связки в art-пикселях.
   * @param reach Расстояние между целями в единицах поля.
   *
   * @returns Масштаб спрайтов узла.
   */
  linkScale(cue: { scale?: number }, pivotX: number, reach: number): number {
    const multiplier = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;
    const natural = Math.max(1, pivotX);

    return (Math.max(0, reach) / natural) * multiplier;
  }

  /**
   * Масштаб конусного листа: его дальность совпадает с длиной конуса.
   *
   * В отличие от связки конус растягивается на длину области с вершиной в
   * кастере; экранный минимум здесь тоже не работает, иначе пламя вылезет
   * за границу конуса.
   *
   * @param cue Множитель правила.
   * @param reach Дальность листа от pivot до дуги, art-пиксели.
   * @param length Длина конуса в единицах мира.
   *
   * @returns Масштаб спрайтов узла.
   */
  coneScale(cue: { scale?: number }, reach: number, length: number): number {
    const multiplier = cue.scale !== undefined && cue.scale > 0 ? cue.scale : 1;
    const natural = Math.max(1, reach);

    return (Math.max(0, length) / natural) * multiplier;
  }

  /** Читает картинку и нарезает её на кадры. */
  private async read(
    imageUrl: string,
    sheet: SceneEffectSheet,
    filter: 'nearest' | 'linear',
  ): Promise<SceneEffectSheetTextures> {
    const image = new Image();
    image.src = imageUrl;
    await image.decode();

    const source = TextureSource.from(image);
    source.scaleMode = filter;
    // Мип-уровни нужны только линейной фильтрации: у nearest они дают кашу.
    source.autoGenerateMipmaps = filter === 'linear';

    const frames = sheet.frames.map(
      (item) =>
        new Texture({
          source,
          frame: new Rectangle(item.frame.x, item.frame.y, item.frame.w, item.frame.h),
        }),
    );

    const first = sheet.frames[0]?.frame;
    const pixelfx = sheet.meta.pixelfx;

    return {
      frames,
      fps: pixelfx.fps,
      frame: {
        x: 0,
        y: 0,
        w: first?.w ?? pixelfx.frameSize[0],
        h: first?.h ?? pixelfx.frameSize[1],
      },
      pivot: { x: pixelfx.pivot[0], y: pixelfx.pivot[1] },
      loop: pixelfx.loop === true,
      orbitFront: Array.isArray(pixelfx.orbitFront) ? pixelfx.orbitFront : null,
      orbitScale: typeof pixelfx.orbitScale === 'number' ? pixelfx.orbitScale : SCENE_FX_ACTOR.auraScale,
      reach:
        typeof pixelfx.reach === 'number' && pixelfx.reach > 0
          ? pixelfx.reach
          : Math.max(1, (first?.w ?? pixelfx.frameSize[0]) - pixelfx.pivot[0]),
    };
  }
}
