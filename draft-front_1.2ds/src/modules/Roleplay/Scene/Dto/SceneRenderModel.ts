import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';

/** Модель, которую получает renderer. Доменное состояние остаётся снаружи. */
export interface SceneRenderModel {
  activeBoardId: number;
  /** Разрешение локации: единиц сцены в одном ипари. */
  resolution: number;
  boards: SceneBoard[];
  elements: SceneElement[];
  enclosures: SceneEnclosure[];
  /** Сетка рисуется поверх содержимого, а не под террейном. */
  gridOnTop?: boolean;
  /** Явно включённая сетка сцены (в любом режиме просмотра). */
  showGrid?: boolean;
  snapToGrid?: boolean;
  selection: number[];
  mode: 'edit' | 'preview' | 'play';
}
