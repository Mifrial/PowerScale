import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneAreaTarget } from '@/modules/Roleplay/Scene/Dto/SceneAreaTarget';

/** Геометрический предпросмотр области на поле: контур и дуга допустимого наведения. */
export interface SceneAreaPreview {
  /** Поле, в координатах которого заданы точки. */
  boardId: number;
  /** Замкнутый контур области; первый и последний точки не дублируются. */
  points: ScenePoint[];
  /** Дуга допустимых направлений оси; пусто — направление не подсказывается. */
  guide: ScenePoint[];
  /** Круги фигур, которые попадают под действие. */
  targets: SceneAreaTarget[];
}
