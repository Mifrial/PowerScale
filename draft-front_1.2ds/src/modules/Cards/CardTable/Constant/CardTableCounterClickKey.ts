import type { InjectionKey } from 'vue';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';

/** Клик по жетону/счётчику карты: открыть правку значения. */
export const CARD_TABLE_COUNTER_CLICK_KEY: InjectionKey<
  (card: CardInstanceView, zone: CardTableZone, type: string) => void
> = Symbol('cardTableCounterClick');
