import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapAreaGroup } from '@/modules/Roleplay/Map/Dto/MapAreaGroup';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapSpriteAsset } from '@/modules/Roleplay/Map/Dto/MapSpriteAsset';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';

export interface MapDetail extends MapSummary {
  canEdit: boolean;
  variants: MapVariant[];
  nodes: MapNode[];
  areas: MapArea[];
  groups: MapAreaGroup[];
  lines: MapLine[];
  symbols: MapSymbol[];
  /** Спрайты засева, отданные сервером для чужой карты (например, в игре). */
  spriteAssets?: MapSpriteAsset[];
}
