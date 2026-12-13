import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Кадр набора в ответе `standee.list`: файл и поправки вида. */
export interface StandeeFrame {
  /** Вид, к которому относится кадр. */
  view: SceneStandeeView;
  /** Id ассета библиотеки. */
  assetId: number;
  /** Публичный id файла кадра; null — файл пропал или архивирован. */
  publicId: string | null;
  /** Публичный id производной-превью; null — производная не построена. */
  previewPublicId: string | null;
  /** Ширина файла, px. */
  width: number | null;
  /** Высота файла, px. */
  height: number | null;
  /** Сдвиг вида по X; null — значение набора. */
  offsetX: number | null;
  /** Сдвиг вида по Y; null — значение набора. */
  offsetY: number | null;
  /** Дополнительный масштаб вида; null — значение набора. */
  scale: number | null;
  /** Произвольные метаданные кадра. */
  meta: unknown;
}
