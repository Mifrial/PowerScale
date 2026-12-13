import type { Texture } from 'pixi.js';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';

/** Кадр набора, готовый к отрисовке. */
export interface SceneStandeeFrame {
  /** Текстура кадра. */
  texture: Texture;
  /** Кадр отражается по X: левые сектора взгляда. */
  mirrored: boolean;
  /** Геометрия холста набора. */
  geometry: SceneStandeeGeometry;
  /** Сдвиг кадра по X в пикселях холста. */
  offsetX: number;
  /** Сдвиг кадра по Y в пикселях холста. */
  offsetY: number;
  /** Дополнительный масштаб поверх `height / designHeight`. */
  scale: number;
  /** Публичный id ассета: входит в ключ фигуры. */
  publicId: string;
  /** Ревизия набора: правка геометрии перерисовывает фигуру без смены файла. */
  revision: string;
}
