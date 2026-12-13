import type { SceneStandeeFrameSource } from '@/modules/Roleplay/Scene/Dto/SceneStandeeFrameSource';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Набор кадров стендалки: общий холст и по одному изображению на базовый вид. */
export interface SceneStandeePack {
  /** Код набора: неизменен и служит ключом каталога. */
  code: string;
  /** Ревизия набора: меняется при правке файлов и геометрии. */
  revision: string;
  /** Геометрия общего холста. */
  geometry: SceneStandeeGeometry;
  /** Кадры по видам; отсутствующий вид рисуется силуэтом. */
  views: Partial<Record<SceneStandeeView, SceneStandeeFrameSource>>;
}
