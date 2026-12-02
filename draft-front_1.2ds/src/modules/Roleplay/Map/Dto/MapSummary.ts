import type { MapVisibility } from '@/modules/Roleplay/Map/Enum/MapVisibility';

export interface MapSummary {
  id: number;
  ownerId: number;
  name: string;
  description: string;
  visibility: MapVisibility;
  /** Вид карты: art или region; нет — art. */
  kind?: 'art' | 'region';
  /** Папка библиотеки или '' для корня. */
  folderCode: string;
  /** Плотность заливки объектов по умолчанию, 0–100. */
  fillOpacity: number;
  isArchived: boolean;
  version: number;
  updatedBy: number | null;
  createdAt: number;
  updatedAt: number;
}
