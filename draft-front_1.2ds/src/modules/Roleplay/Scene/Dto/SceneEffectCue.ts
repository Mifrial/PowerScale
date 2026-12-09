import type { SceneEffectSheetId } from '@/modules/Roleplay/Scene/Enum/SceneEffectSheetId';
import type { SceneFxMode } from '@/modules/Roleplay/Scene/Enum/SceneFxMode';

/** Заказ на одноразовый эффект: что играем и в какой точке сцены. */
export interface SceneEffectCue {
  /** Запечённый лист из `SCENE_FX_SHEETS`. */
  id: SceneEffectSheetId;
  /** Мировые координаты точки удара: pivot листа садится именно сюда. */
  x: number;
  y: number;
  /** Поле, в координатах которого задана точка; по умолчанию — активное. */
  boardId?: number;
  /** Фигура, которую накрывает удар: она получает реакцию из `SCENE_FX_HITS`. */
  targetActorId?: number;
  /** Как масштабировать и фильтровать лист; по умолчанию — `soft`. */
  mode?: SceneFxMode;
  /**
   * Множитель к масштабу режима: подгонка эффекта под размер фигуры.
   * Нет — ровно масштаб режима; в бою не задаётся.
   */
  scale?: number;
}
