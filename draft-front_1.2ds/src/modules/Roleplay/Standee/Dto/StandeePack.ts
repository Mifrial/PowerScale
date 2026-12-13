import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import type { StandeeFrame } from '@/modules/Roleplay/Standee/Dto/StandeeFrame';

/** Набор кадров в ответе `standee.list`. */
export interface StandeePack {
  /** Id набора. */
  id: number;
  /** Неизменный код набора. */
  code: string;
  /** Название для выбора. */
  title: string;
  /** Порядок в списке. */
  sortOrder: number;
  /** Активен: сцена рисует набор. */
  isActive: boolean;
  /** Показан в выборе внешности персонажа. */
  isListed: boolean;
  /** Геометрия общего холста; `scale` — проценты админки (100 = 1.0). */
  geometry: SceneStandeeGeometry;
  /** Кадры по видам. */
  views: Partial<Record<SceneStandeeView, StandeeFrame>>;
  /** Публичный id переднего кадра для карточки выбора. */
  previewPublicId: string | null;
  /** Виды без пригодного файла. */
  missingViews: SceneStandeeView[];
  /** Набор нельзя рисовать целиком. */
  isBroken: boolean;
  /** Ревизия набора: время правки и публичные id кадров. */
  revision: string;
}
