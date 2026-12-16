import type { Texture } from 'pixi.js';
import type { SceneEffectSheetRect } from '@/modules/Roleplay/Scene/Dto/SceneEffectSheet';

/** Загруженный лист: готовые текстуры кадров и геометрия привязки. */
export interface SceneEffectSheetTextures {
  /** Кадры по порядку; источник один на весь лист. */
  frames: Texture[];
  /** Кадров в секунду: длительность берём из метаданных листа. */
  fps: number;
  /** Размер кадра в art-пикселях. */
  frame: SceneEffectSheetRect;
  /** Точка привязки в art-пикселях внутри кадра. */
  pivot: { x: number; y: number };
  /** Лист зациклен: аура играет его по кругу, одноразовый узел всё равно снимет. */
  loop: boolean;
  /** По кадру признак «рисовать перед фигурой»; null — всегда перед. */
  orbitFront: readonly boolean[] | null;
  /** Доля масштаба фигуры для ауры. */
  orbitScale: number;
  /** Дальность конусного листа от pivot до дуги, art-пиксели. */
  reach: number;
}
