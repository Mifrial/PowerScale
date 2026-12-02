import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapAreaGroup } from '@/modules/Roleplay/Map/Dto/MapAreaGroup';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSaveVariant } from '@/modules/Roleplay/Map/Dto/MapSaveVariant';
import type { MapVisibility } from '@/modules/Roleplay/Map/Enum/MapVisibility';

/** Снимок карты для `map.save`. */
export interface MapSnapshot {
  name: string;
  description: string;
  visibility: MapVisibility;
  /** Вид карты: art или region. */
  kind?: 'art' | 'region';
  /** Плотность заливки объектов по умолчанию, 0–100. */
  fillOpacity: number;
  variants: MapSaveVariant[];
  nodes: MapNode[];
  areas: MapArea[];
  groups: MapAreaGroup[];
  lines: MapLine[];
  symbols: MapSymbol[];
}
