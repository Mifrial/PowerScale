import type { MapPlacement } from '@/modules/Roleplay/Map/Dto/MapPlacement';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';

export interface MapNode {
  id: number;
  name: string;
  shortInfo: string;
  publicInfo?: string;
  gmInfo?: string;
  linkedMapId: number | null;
  /** Видимая цель ссылки; null — ссылки нет или цель недоступна. */
  linkedMap: MapLinkTarget | null;
  icon: string;
  placements: MapPlacement[];
}
