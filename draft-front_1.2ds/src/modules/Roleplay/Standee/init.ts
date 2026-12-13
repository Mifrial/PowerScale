import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { accessService, registerAdminSection, registerPermissionCategory } from '@/modules/Core/User/init';
import type { User } from '@/modules/Core/User/Dto/User';
import { registerMenuContribution, registerMenuItem } from '@/modules/Core/UI/init';
import { STANDEE_PERMISSION_CATEGORY } from '@/modules/Roleplay/Standee/Constant/Permission/STANDEE_PERMISSION_CATEGORY';
import { STANDEES_ADMIN_SECTION } from '@/modules/Roleplay/Standee/Constant/Permission/STANDEES_ADMIN_SECTION';
import { STANDEES_MENU_ITEM } from '@/modules/Roleplay/Standee/Constant/Navigation/STANDEES_MENU_ITEM';
import type { IStandeeApi } from '@/modules/Roleplay/Standee/Interface/IStandeeApi';

/** Регистрирует транспорт каталога и админки моделек. */
export function registerStandeeApi(api: IStandeeApi): void {
  serviceLocator.set('Roleplay.Standee.Service.StandeeApi', api);
}

/** Транспорт каталога и админки моделек. */
export function getStandeeApi(): IStandeeApi {
  return serviceLocator.get('Roleplay.Standee.Service.StandeeApi');
}

/** Регистрирует права, раздел админки и пункт меню. */
export function registerStandeeModule(): void {
  registerPermissionCategory(STANDEE_PERMISSION_CATEGORY);
  registerAdminSection(STANDEES_ADMIN_SECTION);
  registerMenuContribution({
    id: 'standee.admin',
    apply: (actor) => {
      const user = actor === null || actor === undefined ? null : (actor as User);
      if (!accessService.hasAnyPermission(user, ['standee.view'])) {
        return;
      }
      registerMenuItem(STANDEES_MENU_ITEM);
    },
  });
}

export { useStandeeCatalog } from '@/modules/Roleplay/Standee/Composables/useStandeeCatalog';
export { standeeSceneCatalog } from '@/modules/Roleplay/Standee/Service/Instance/standeeSceneCatalog';
