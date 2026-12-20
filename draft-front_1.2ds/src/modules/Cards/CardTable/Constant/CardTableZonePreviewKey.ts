import type { InjectionKey } from 'vue';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';

/** Наведение на закрытую стопку: показать рубашку до взятия карты. */
export interface CardTableZonePreviewHandlers {
  hoverBack: (zone: CardTableZone) => void;
  leave: (zone: CardTableZone) => void;
}

export const CARD_TABLE_ZONE_PREVIEW_KEY: InjectionKey<CardTableZonePreviewHandlers> = Symbol('cardTableZonePreview');
