import { Texture } from 'pixi.js';
import type { Container } from 'pixi.js';
import { Sprite } from 'pixi.js';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneTextureCache } from '@/modules/Roleplay/Scene/Service/SceneTextureCache';
import { sceneDecorSpritePlacement } from '@/modules/Roleplay/Scene/Service/SceneDecorFrame';

/** Нарисованный декор: спрайт и его размеры нужны для погружения в воду. */
export interface SceneDecorPaint {
  sprite: Sprite;
  width: number;
  height: number;
}

/** Маска по линии воды, в мировых координатах. */
export interface SceneWaterlineMask {
  /** Левый край маски в мире. */
  left: number;
  /** Верхний край маски в мире. */
  top: number;
  /** Ширина и высота маски в единицах сцены. */
  width: number;
  height: number;
  /** Полоса гашения у линии воды, единицы сцены. */
  soft: number;
  /** Форма линии: мировой Y воды в точке X. */
  lineAt: (x: number) => number;
  /** Ключ формы: у каждого предмета своя волна. */
  seed: number;
}

/** Маска подводной части: плотная у линии, гаснет вглубь. */
export interface SceneDepthMask extends SceneWaterlineMask {
  /** Сколько гаснет подводная часть от линии до низа спрайта, единицы сцены. */
  depth: number;
}

/** Мягкая тень декора: 128×64, радиальный градиент. */
const SHADOW_WIDTH = 128;
const SHADOW_HEIGHT = 64;

/**
 * Декор: спрайт с якорем снизу по центру и мягкой тенью.
 *
 * Без ассета остаётся прежний маркер; битая текстура не роняет кадр.
 */
export class SceneDecorService {
  private shadow: Texture | null = null;

  /** Маски линий воды: волна у каждого предмета своя, текстуры переиспользуются. */
  private readonly waterlines = new Map<string, Texture>();

  /** Разрешение маски линии: волна мелкая, края широкие. */
  private static readonly WATERLINE_COLUMNS = 160;

  private static readonly WATERLINE_ROWS = 256;

  constructor(private readonly textures: SceneTextureCache) {}

  /**
   * Рисует декор в слой.
   *
   * @returns спрайт и его размеры; null — нужен fallback-маркер.
   */
  paint(layer: Container, element: SceneElement, resolution: number): SceneDecorPaint | null {
    if (element.shape.type !== 'point' || element.asset === null) {
      return null;
    }

    const texture = this.textures.get(element.asset.publicId);
    if (texture === null) {
      return null;
    }

    const scale = Math.max(1, element.props.scale ?? 100) / 100;
    const size = Math.max(1, resolution) * scale;
    const textureWidth = Math.max(1, texture.width);
    const textureHeight = Math.max(1, texture.height);
    const placement = sceneDecorSpritePlacement(element.asset.contentBox, textureWidth, textureHeight, size);

    const shadow = new Sprite(this.shadowTexture());
    shadow.anchor.set(0.5, 0.5);
    shadow.position.set(element.shape.x, element.shape.y - size * 0.03);
    shadow.width = size * 0.78;
    shadow.height = size * 0.24;
    shadow.alpha = 0.32;
    layer.addChild(shadow);

    // `scale` относится к видимой массе, а не к файлу: прозрачные поля не
    // раздувают объект, а якорь стоит на низу видимой части. Спрайт при этом
    // растягивается на весь файл, поэтому пропорции не меняются.
    const sprite = new Sprite(texture);
    sprite.anchor.set(placement.anchorX, placement.anchorY);
    sprite.position.set(element.shape.x, element.shape.y);
    sprite.width = placement.width;
    sprite.height = placement.height;
    sprite.rotation = ((element.props.rotation ?? 0) * Math.PI) / 180;
    layer.addChild(sprite);

    return { sprite, width: placement.visibleWidth, height: placement.visibleHeight };
  }

  /** Высота якоря декора: нужна для Y-сортировки. */
  anchorY(element: SceneElement): number {
    return element.shape.type === 'point' ? element.shape.y : 0;
  }

  /**
   * Маска надводной части по волнистой линии воды.
   *
   * Верх маски плотный, у линии альфа гаснет полосой `soft`: камень у самой
   * воды полупрозрачен, и кромка не режет спрайт ровной статичной линией.
   * Линию задаёт снаружи та же волна, что и линия воды в сцене, — маска не
   * хранит собственной формы.
   */
  waterlineMask(options: SceneWaterlineMask): Sprite {
    return this.lineSprite(options, false);
  }

  /**
   * Маска подводной части: плотная у линии, гаснет вглубь.
   *
   * Верх маски повторяет ту же волну, что и надводная, поэтому шва между
   * надводной и подводной частью нет. Без этого верх подводной копии был
   * ровной горизонтальной полосой: спрайт гас, а под ним начиналась тёмная
   * вода — тот самый «ровный переход».
   */
  depthMask(options: SceneDepthMask): Sprite {
    return this.lineSprite(options, true);
  }

  /** Освобождает процедурные ресурсы. */
  destroy(): void {
    this.shadow?.destroy(true);
    this.shadow = null;
    for (const texture of this.waterlines.values()) {
      texture.destroy(true);
    }

    this.waterlines.clear();
  }

  /** Спрайт маски линии: одна геометрия для надводной и подводной части. */
  private lineSprite(options: SceneWaterlineMask, wet: boolean): Sprite {
    const sprite = new Sprite(this.lineTexture(options, wet));
    sprite.position.set(options.left, options.top);
    sprite.width = Math.max(1, options.width);
    sprite.height = Math.max(1, options.height);

    return sprite;
  }

  /**
   * Текстура маски линии воды: сверху плотно, книзу гаснет по волне.
   *
   * Альфа считается по колонкам: линия у каждого столбца своя, поэтому край
   * получается волнистым, а не горизонтальным. Текстура кэшируется по форме,
   * иначе каждое перерисовывание плодило бы ресурсы.
   */
  private lineTexture(options: SceneWaterlineMask | SceneDepthMask, wet: boolean): Texture {
    const columns = SceneDecorService.WATERLINE_COLUMNS;
    const rows = SceneDecorService.WATERLINE_ROWS;
    const soft = Math.max(1, options.soft);
    const depth = Math.max(1, 'depth' in options ? options.depth : 1);
    const key = [
      options.seed,
      wet ? 'wet' : 'dry',
      Math.round(options.width),
      Math.round(options.height),
      Math.round(soft),
      Math.round(options.top),
      Math.round(depth),
    ].join(':');
    const cached = this.waterlines.get(key);
    if (cached !== undefined) {
      return cached;
    }

    const canvas = document.createElement('canvas');
    canvas.width = columns;
    canvas.height = rows;
    const context = canvas.getContext('2d');
    if (context !== null) {
      const image = context.createImageData(columns, rows);
      for (let column = 0; column < columns; column += 1) {
        const x = options.left + ((column + 0.5) / columns) * options.width;
        const line = options.lineAt(x);
        for (let row = 0; row < rows; row += 1) {
          const y = options.top + ((row + 0.5) / rows) * options.height;
          // Над линией маска надводной части гаснет полосой `soft`; подводная
          // плотная у той же линии и гаснет вглубь: шва между копиями нет.
          // Направление важно: у дна копия почти растворяется в воде, а внизу
          // спрайта не просвечивает чёрной полосой.
          const alpha = wet
            ? y <= line
              ? Math.min(1, (line - y) / soft)
              : Math.max(0, Math.min(1, 1 - (y - line) / depth))
            : Math.max(0, Math.min(1, (line - y) / soft));
          const index = (row * columns + column) * 4;
          image.data[index] = 255;
          image.data[index + 1] = 255;
          image.data[index + 2] = 255;
          image.data[index + 3] = Math.round(alpha * 255);
        }
      }

      context.putImageData(image, 0, 0);
    }

    const texture = Texture.from(canvas);
    // Кэш не должен расти бесконечно: предметов с кромкой немного, но зум и
    // масштаб меняют ключ. Самые старые формы освобождаются.
    if (this.waterlines.size >= 32) {
      const oldest = this.waterlines.keys().next();
      if (!oldest.done) {
        this.waterlines.get(oldest.value)?.destroy(true);
        this.waterlines.delete(oldest.value);
      }
    }

    this.waterlines.set(key, texture);

    return texture;
  }

  private shadowTexture(): Texture {
    if (this.shadow !== null) {
      return this.shadow;
    }

    const canvas = document.createElement('canvas');
    canvas.width = SHADOW_WIDTH;
    canvas.height = SHADOW_HEIGHT;
    const context = canvas.getContext('2d');
    if (context !== null) {
      context.translate(SHADOW_WIDTH / 2, SHADOW_HEIGHT / 2);
      context.scale(1, SHADOW_HEIGHT / SHADOW_WIDTH);
      const gradient = context.createRadialGradient(0, 0, 0, 0, 0, SHADOW_WIDTH / 2);
      gradient.addColorStop(0, 'rgba(15, 23, 42, 0.55)');
      gradient.addColorStop(0.55, 'rgba(15, 23, 42, 0.22)');
      gradient.addColorStop(1, 'rgba(15, 23, 42, 0)');
      context.fillStyle = gradient;
      context.fillRect(-SHADOW_WIDTH / 2, -SHADOW_WIDTH / 2, SHADOW_WIDTH, SHADOW_WIDTH);
    }

    this.shadow = Texture.from(canvas);

    return this.shadow;
  }
}
