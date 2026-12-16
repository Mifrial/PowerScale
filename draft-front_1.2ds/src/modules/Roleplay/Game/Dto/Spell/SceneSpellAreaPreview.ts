import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneStrikeDistanceReason } from '@/modules/Roleplay/Game/Enum/SceneStrikeDistanceReason';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/** Геометрия и цели конуса по сцене для одного направления оси. */
export interface SceneSpellAreaPreview {
  /** Ключи участников боя, попавших в конус. */
  keys: CombatEntityKey[];
  /** Причина отказа сцены; null — конус построен. */
  reason: SceneStrikeDistanceReason | null;
  /** Итоговое направление оси после прижатия к фронтальной арке, градусы. */
  direction: number;
  /** Взгляд кастера, градусы. */
  facing: number;
  /** Полуширина раствора конуса, градусы. */
  halfAngle: number;
  /** Допустимый доворот оси от взгляда, градусы. */
  maxDeflection: number;
  /** Длина конуса в единицах сцены. */
  lengthUnits: number;
  /** Поле кастера; null — кастер не размещён. */
  boardId: number | null;
  /** Id фигуры кастера; null — фигура не найдена. */
  casterPieceId: number | null;
  /** Вершина конуса в координатах поля; null — конус не построен. */
  apex: ScenePoint | null;
  /** Замкнутый контур силуэта конуса в координатах поля. */
  points: ScenePoint[];
  /** Дуга допустимых направлений оси от вершины. */
  guide: ScenePoint[];
  /** Id фигур, которые реально попадают под действие. */
  targetPieceIds: number[];
}
