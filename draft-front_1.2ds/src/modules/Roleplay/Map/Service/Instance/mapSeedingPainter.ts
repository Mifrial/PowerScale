import { MapSeedingPainter } from '@/modules/Roleplay/Map/Service/MapSeedingPainter';
import { mapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/Instance/mapSpriteAnchorService';

export const mapSeedingPainter = new MapSeedingPainter(mapSpriteAnchorService);
