import { defineAsyncComponent } from 'vue';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { registerMenuItem } from '@/modules/Core/UI/init';
import type { ICardDecksApi } from '@/modules/Cards/CardDeck/Interface/ICardDecksApi';
import { CARD_DECKS_MENU_ITEM } from '@/modules/Cards/CardDeck/Constant/Navigation/CARD_DECKS_MENU_ITEM';
import { useCardDeckCrumbStore } from '@/modules/Cards/CardDeck/Store/crumbs';

export const CardDecksPage = defineAsyncComponent(() => import('@/modules/Cards/CardDeck/Page/CardDecksPage.vue'));
export const CardDeckPage = defineAsyncComponent(() => import('@/modules/Cards/CardDeck/Page/CardDeckPage.vue'));

/** Запоминает название колоды для хлебных крошек. */
export function setCardDeckTitle(deckId: string | number, title: string): void {
  useCardDeckCrumbStore().setDeckTitle(deckId, title);
}

/** Возвращает сохранённое название колоды для крошек. */
export function getCardDeckTitle(deckId: string | number): string | null {
  return useCardDeckCrumbStore().getDeckTitle(deckId);
}

/** Регистрирует транспорт колод. */
export function registerCardDecksApi(api: ICardDecksApi): void {
  serviceLocator.set('Cards.CardDeck.Service.CardDeckApi', api);
}

/** Возвращает транспорт колод. */
export function getCardDecksApi(): ICardDecksApi {
  return serviceLocator.get('Cards.CardDeck.Service.CardDeckApi');
}

/** Регистрирует пункт меню колод. */
export function registerCardDeckModule(): void {
  registerMenuItem(CARD_DECKS_MENU_ITEM);
}
