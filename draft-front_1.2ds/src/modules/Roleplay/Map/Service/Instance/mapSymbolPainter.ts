import { MapSymbolPainter } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';
import { mapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/Instance/mapSpriteAnchorService';
import { mapSymbolShadowPainter } from '@/modules/Roleplay/Map/Service/Instance/mapSymbolShadowPainter';

export const mapSymbolPainter = new MapSymbolPainter(mapSpriteAnchorService, mapSymbolShadowPainter);
