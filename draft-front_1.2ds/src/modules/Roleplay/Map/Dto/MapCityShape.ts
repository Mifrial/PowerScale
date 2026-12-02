import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';

/** Контур города: центр, радиус и три фазы гармоник. */
export interface MapCityShape {
  center: MapPoint;
  radius: number;
  irregularity: number;
  phases: [number, number, number];
}
