import { BestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/BestiaryPackFileTreeService';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';

export const bestiaryPackFileTreeService = new BestiaryPackFileTreeService(bestiarySectionTreeService);
