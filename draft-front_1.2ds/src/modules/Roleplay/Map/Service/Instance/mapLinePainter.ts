import { MapLinePainter } from '@/modules/Roleplay/Map/Service/MapLinePainter';
import { mapRenderService } from '@/modules/Roleplay/Map/Service/Instance/mapRenderService';
import { mapRibbonService } from '@/modules/Roleplay/Map/Service/Instance/mapRibbonService';

/** Готовый painter лент: реки и дороги. */
export const mapLinePainter = new MapLinePainter(mapRibbonService, mapRenderService);
