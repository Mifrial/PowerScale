import { MapGroundPainter } from '@/modules/Roleplay/Map/Service/MapGroundPainter';
import { mapGeometryService } from '@/modules/Roleplay/Map/Service/Instance/mapGeometryService';

/** Готовая подложка областей. */
export const mapGroundPainter = new MapGroundPainter(mapGeometryService);
