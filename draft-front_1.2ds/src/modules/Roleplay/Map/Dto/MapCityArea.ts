import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/** Область штампа вместе с путём: черновик принимает их парой. */
export interface MapCityArea {
  edit: MapAreaEdit;
  path: MapPoint[];
}
