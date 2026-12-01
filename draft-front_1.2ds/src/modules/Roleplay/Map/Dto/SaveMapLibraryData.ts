import type { MapVisibility } from '@/modules/Roleplay/Map/Enum/MapVisibility';

/** Настройки библиотеки карт. */
export interface SaveMapLibraryData {
  name: string;
  description: string;
  visibility: MapVisibility;
}
