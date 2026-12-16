import { defineAsyncComponent } from 'vue';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { accessService, registerAdminSection, registerPermissionCategory } from '@/modules/Core/User/init';
import { registerMenuContribution, registerMenuItem, registerMenuSection } from '@/modules/Core/UI/init';
import type { User } from '@/modules/Core/User/Dto/User';
import type { ICardRulesetsApi } from '@/modules/Cards/Card/Interface/ICardRulesetsApi';
import type { ICardRulesetsAdminApi } from '@/modules/Cards/Card/Interface/ICardRulesetsAdminApi';
import { CARDS_MENU_SECTION } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION';
import { CARDS_PERMISSION_CATEGORY } from '@/modules/Cards/Card/Constant/Permission/CARDS_PERMISSION_CATEGORY';
import { CARD_RULESETS_ADMIN_SECTION } from '@/modules/Cards/Card/Constant/Permission/CARD_RULESETS_ADMIN_SECTION';
import { CARD_RULESETS_ADMIN_MENU_ITEM } from '@/modules/Cards/Card/Constant/Navigation/CARD_RULESETS_ADMIN_MENU_ITEM';
import { typeSchemaService } from '@/modules/Cards/Card/Service/Instance/typeSchemaService';

export const CardRulesetsPage = defineAsyncComponent(() => import('@/modules/Cards/Card/Page/CardRulesetsPage.vue'));
export const CardRulesetEditorPage = defineAsyncComponent(
  () => import('@/modules/Cards/Card/Page/CardRulesetEditorPage.vue'),
);
export { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';
export { manifestValidationService } from '@/modules/Cards/Card/Service/Instance/manifestValidationService';
export { manifestTemplateService } from '@/modules/Cards/Card/Service/Instance/manifestTemplateService';

/** Возвращает сервис объединения типов карты. */
export function getTypeSchemaService() {
  return typeSchemaService;
}

/** Регистрирует транспорт систем правил Cards. */
export function registerCardRulesetsApi(api: ICardRulesetsApi): void {
  serviceLocator.set('Cards.Card.Service.CardRulesetsApi', api);
}

/** Возвращает транспорт систем правил Cards. */
export function getCardRulesetsApi(): ICardRulesetsApi {
  return serviceLocator.get('Cards.Card.Service.CardRulesetsApi');
}

/** Регистрирует админский транспорт систем правил. */
export function registerCardRulesetsAdminApi(api: ICardRulesetsAdminApi): void {
  serviceLocator.set('Cards.Card.Service.CardRulesetsAdminApi', api);
}

/** Возвращает админский транспорт систем правил. */
export function getCardRulesetsAdminApi(): ICardRulesetsAdminApi {
  return serviceLocator.get('Cards.Card.Service.CardRulesetsAdminApi');
}

/** Регистрирует секцию меню, категорию прав и админ-вклад редактора манифеста. */
export function registerCardModule(): void {
  registerMenuSection(CARDS_MENU_SECTION);
  registerPermissionCategory(CARDS_PERMISSION_CATEGORY);
  registerAdminSection(CARD_RULESETS_ADMIN_SECTION);
  registerMenuContribution({
    id: 'cards.rulesets.admin',
    apply: (actor) => {
      const user = actor === null || actor === undefined ? null : (actor as User);
      if (!accessService.hasAnyPermission(user, ['cardRuleset.manage'])) return;
      registerMenuItem(CARD_RULESETS_ADMIN_MENU_ITEM);
    },
  });
}
