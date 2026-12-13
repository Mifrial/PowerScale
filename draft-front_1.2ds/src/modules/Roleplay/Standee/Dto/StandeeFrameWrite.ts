import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Запись готового кадра: файл и необязательные поправки вида. */
export interface StandeeFrameWrite {
  /** Публичный id загруженного PNG. */
  filePublicId?: string;
  /** Id ассета из библиотеки, если файл уже заведён. */
  assetId?: number;
  /** Свой сдвиг вида; null — снять переопределение. */
  offsetX?: number | null;
  /** Свой сдвиг вида; null — снять переопределение. */
  offsetY?: number | null;
  /** Свой масштаб вида, проценты; null — снять переопределение. */
  scale?: number | null;
  /** Данные сборки: режим, опорные линии, исходник. */
  meta?: Record<string, unknown> | null;
}

/** Вид и запись кадра. */
export interface StandeeFrameRequest extends StandeeFrameWrite {
  /** Вид кадра. */
  view: SceneStandeeView;
}
