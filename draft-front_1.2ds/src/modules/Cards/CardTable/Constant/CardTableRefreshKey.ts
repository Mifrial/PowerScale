import type { InjectionKey } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';

/** Конвейер снапшота страницы стола для конфликт-refresh вложенных мутаций. */
export const CARD_TABLE_REFRESH_KEY: InjectionKey<() => Promise<CardTableDetail | null>> = Symbol('cardTableRefresh');
