import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/** Что нужно для постройки: параметры диалога, центр и готовый узел. */
export interface MapCityStampInput extends MapCityOptions {
  center: MapPoint;
  /** Узел, к которому привязывается пятно; штамп создаёт его заранее. */
  nodeId: number | null;
}
