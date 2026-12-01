import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import type { MapLibrary } from '@/modules/Roleplay/Map/Dto/MapLibrary';

/** Ответ `map.getLibrary`: библиотека с деревом папок и счётчиками. */
export interface MapLibraryView {
  library: MapLibrary;
  folders: MapFolder[];
  totalMaps: number;
}
