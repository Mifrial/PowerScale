import type { InjectionKey } from 'vue';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';

/** Наведение/уход/перетаскивание карты в руке: превью показывается, пока курсор на карте. */
export interface CardTableHandPreviewHandlers {
  hover: (card: CardInstanceView, zone: CardTableZone) => void;
  leave: (card: CardInstanceView) => void;
  dragStart: () => void;
}

export const CARD_TABLE_HAND_PREVIEW_KEY: InjectionKey<CardTableHandPreviewHandlers> = Symbol('cardTableHandPreview');
