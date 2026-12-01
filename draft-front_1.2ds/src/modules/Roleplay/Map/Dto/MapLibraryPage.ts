import type { MapLibraryCatalogItem } from '@/modules/Roleplay/Map/Dto/MapLibraryCatalogItem';

/** Страница каталога библиотек. */
export interface MapLibraryPage {
  items: MapLibraryCatalogItem[];
  total: number;
}
