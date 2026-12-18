import { defineAsyncComponent } from 'vue';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { useCardSetCrumbStore } from '@/modules/Cards/CardSet/Store/crumbs';
import { registerMenuItem } from '@/modules/Core/UI/init';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';
import { CARD_SETS_MENU_ITEM } from '@/modules/Cards/CardSet/Constant/Navigation/CARD_SETS_MENU_ITEM';
import { manifestLookupService } from '@/modules/Cards/CardSet/Service/Instance/manifestLookupService';
import { cardDefinitionViewService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionViewService';

export const CardSetsPage = defineAsyncComponent(() => import('@/modules/Cards/CardSet/Page/CardSetsPage.vue'));
export const CardSetPage = defineAsyncComponent(() => import('@/modules/Cards/CardSet/Page/CardSetPage.vue'));
export const CardDefinitionPage = defineAsyncComponent(
  () => import('@/modules/Cards/CardSet/Page/CardDefinitionPage.vue'),
);
export const CardPreview = defineAsyncComponent(() => import('@/modules/Cards/CardSet/Component/CardPreview.vue'));
export const CardImagePreview = defineAsyncComponent(
  () => import('@/modules/Cards/CardSet/Component/CardImagePreview.vue'),
);

/** Возвращает сервис поиска манифестов систем правил. */
export function getManifestLookupService() {
  return manifestLookupService;
}

/** Возвращает сервис сборки view-модели карты. */
export function getCardDefinitionViewService() {
  return cardDefinitionViewService;
}

/** Запоминает название набора для хлебных крошек. */
export function setCardSetTitle(setId: string | number, title: string): void {
  useCardSetCrumbStore().setSetTitle(setId, title);
}

/** Возвращает сохранённое название набора для крошек. */
export function getCardSetTitle(setId: string | number): string | null {
  return useCardSetCrumbStore().getSetTitle(setId);
}

/** Регистрирует транспорт наборов и карт. */
export function registerCardSetsApi(api: ICardSetsApi): void {
  serviceLocator.set('Cards.CardSet.Service.CardSetApi', api);
}

/** Возвращает транспорт наборов и карт. */
export function getCardSetsApi(): ICardSetsApi {
  return serviceLocator.get('Cards.CardSet.Service.CardSetApi');
}

/** Регистрирует пункт меню наборов карт. */
export function registerCardSetModule(): void {
  registerMenuItem(CARD_SETS_MENU_ITEM);
}
