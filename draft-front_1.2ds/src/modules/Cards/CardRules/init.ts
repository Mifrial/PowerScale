import { defineAsyncComponent } from 'vue';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { accessService, registerAdminSection } from '@/modules/Core/User/init';
import { registerMenuContribution, registerMenuItem } from '@/modules/Core/UI/init';
import type { User } from '@/modules/Core/User/Dto/User';
import type { ICardGuidesApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesApi';
import type { ICardGuidesAdminApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesAdminApi';
import { CARD_RULES_MENU_ITEM } from '@/modules/Cards/CardRules/Constant/Navigation/CARD_RULES_MENU_ITEM';
import { CARD_RULES_ADMIN_MENU_ITEM } from '@/modules/Cards/CardRules/Constant/Navigation/CARD_RULES_ADMIN_MENU_ITEM';
import { CARD_RULES_ADMIN_SECTION } from '@/modules/Cards/CardRules/Constant/Permission/CARD_RULES_ADMIN_SECTION';

export const CardGuidePage = defineAsyncComponent(() => import('@/modules/Cards/CardRules/Page/CardGuidePage.vue'));
export const CardGuideAdminPage = defineAsyncComponent(
  () => import('@/modules/Cards/CardRules/Page/CardGuideAdminPage.vue'),
);
export { cardGuideValidationService } from '@/modules/Cards/CardRules/Service/Instance/cardGuideValidationService';
export { cardGuideViewService } from '@/modules/Cards/CardRules/Service/Instance/cardGuideViewService';

/** Регистрирует публичный транспорт разделов правил. */
export function registerCardGuidesApi(api: ICardGuidesApi): void {
  serviceLocator.set('Cards.CardRules.Service.CardGuidesApi', api);
}

/** Возвращает публичный транспорт разделов правил. */
export function getCardGuidesApi(): ICardGuidesApi {
  return serviceLocator.get('Cards.CardRules.Service.CardGuidesApi');
}

/** Регистрирует админский транспорт разделов правил. */
export function registerCardGuidesAdminApi(api: ICardGuidesAdminApi): void {
  serviceLocator.set('Cards.CardRules.Service.CardGuidesAdminApi', api);
}

/** Возвращает админский транспорт разделов правил. */
export function getCardGuidesAdminApi(): ICardGuidesAdminApi {
  return serviceLocator.get('Cards.CardRules.Service.CardGuidesAdminApi');
}

/** Регистрирует публичный пункт правил, админ-вклад и секцию админки. */
export function registerCardRulesModule(): void {
  registerMenuItem(CARD_RULES_MENU_ITEM);
  registerAdminSection(CARD_RULES_ADMIN_SECTION);
  registerMenuContribution({
    id: 'cards.rules.admin',
    apply: (actor) => {
      const user = actor === null || actor === undefined ? null : (actor as User);
      if (!accessService.hasAnyPermission(user, ['cardRules.manage'])) return;
      registerMenuItem(CARD_RULES_ADMIN_MENU_ITEM);
    },
  });
}
