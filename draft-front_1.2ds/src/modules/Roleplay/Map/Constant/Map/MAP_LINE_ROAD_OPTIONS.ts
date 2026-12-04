import type { MapLineRoad } from '@/modules/Roleplay/Map/Enum/MapLineRoad';

/** Покрытия дороги для выбора в карточке линии. */
export const MAP_LINE_ROAD_OPTIONS: { value: MapLineRoad; title: string }[] = [
  { value: 'dirt', title: 'Грунт' },
  { value: 'paved', title: 'Мостовая' },
];
