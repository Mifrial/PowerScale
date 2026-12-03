import { MapSymbolPainter } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';
import { mapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/Instance/mapSpriteAnchorService';

export const mapSymbolPainter = new MapSymbolPainter(mapSpriteAnchorService);
