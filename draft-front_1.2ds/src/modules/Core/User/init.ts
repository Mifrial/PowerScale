import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { defineAsyncComponent } from 'vue';
import type { IUserApi } from '@/modules/Core/User/Interface/IUserApi';
import type { IGroupApi } from '@/modules/Core/User/Interface/IGroupApi';
import type { ProfileSection } from '@/modules/Core/User/Dto/ProfileSection';
import type { UserEditSection } from '@/modules/Core/User/Dto/UserEditSection';
import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';
import type { AdminSection } from '@/modules/Core/User/Interface/AdminSection';
import { accessService } from '@/modules/Core/User/Service/Instance/accessService';
import type { User } from '@/modules/Core/User/Dto/User';
import { USER_PERMISSION_CATEGORY } from '@/modules/Core/User/Constant/Permission/USER_PERMISSION_CATEGORY';
import { USER_GROUP_PERMISSION_CATEGORY } from '@/modules/Core/User/Constant/Permission/USER_GROUP_PERMISSION_CATEGORY';
import { GROUPS_ADMIN_SECTION } from '@/modules/Core/User/Constant/Permission/GROUPS_ADMIN_SECTION';
import { ADMINISTRATION_MENU_SECTION } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION';
import { USERS_MENU_ITEM } from '@/modules/Core/User/Constant/Navigation/USERS_MENU_ITEM';
import { GROUPS_MENU_ITEM } from '@/modules/Core/User/Constant/Navigation/GROUPS_MENU_ITEM';
import { registerMenuContribution, registerMenuItem, registerMenuSection } from '@/modules/Core/UI/init';
import { fieldTypeRegistry } from '@/modules/Core/UI/Service/Instance/fieldTypeRegistry';
import { UserFieldTypeInterpreter } from '@/modules/Core/User/Service/Field/UserFieldTypeInterpreter';
import { PermissionKeyService } from '@/modules/Core/User/Service/PermissionKeyService';

const UserSelectFilter = defineAsyncComponent(
  () => import('@/modules/Core/User/Component/Filter/UserSelectFilter.vue'),
);

export { accessService } from '@/modules/Core/User/Service/Instance/accessService';
export { useUserStore } from '@/modules/Core/User/Store/users';
export { currentUserSessionService } from '@/modules/Core/User/Service/Instance/currentUserSessionService';
export { useCurrentUser } from '@/modules/Core/User/Composables/useCurrentUser';
export { useUserCatalog } from '@/modules/Core/User/Composables/useUserCatalog';
export { displayName } from '@/modules/Core/User/Utils/displayName';
export { initials } from '@/modules/Core/User/Utils/initials';

export const UserProfileSlider = defineAsyncComponent(
  () => import('@/modules/Core/User/Component/UserProfileSlider.vue'),
);

export const UserAvatar = defineAsyncComponent(() => import('@/modules/Core/User/Component/UserAvatar.vue'));

export function registerUserApi(api: IUserApi): void {
  serviceLocator.set('Core.User.Service.UserApi', api);
}

export function getUserApi(): IUserApi {
  return serviceLocator.get('Core.User.Service.UserApi');
}

export function registerGroupApi(api: IGroupApi): void {
  serviceLocator.set('Core.User.Service.GroupApi', api);
}

export function getGroupApi(): IGroupApi {
  return serviceLocator.get('Core.User.Service.GroupApi');
}

const profileSections: ProfileSection[] = [];

export function registerProfileSection(section: ProfileSection): void {
  if (!profileSections.some((s) => s.id === section.id)) {
    profileSections.push(section);
  }
}

export function getProfileSections(): ProfileSection[] {
  return profileSections;
}

const userEditSections: UserEditSection[] = [];

export function registerUserEditSection(section: UserEditSection): void {
  if (!userEditSections.some((s) => s.id === section.id)) {
    userEditSections.push(section);
  }
}

export function getUserEditSections(): UserEditSection[] {
  return userEditSections;
}

const permissionCategories: PermissionCategory[] = [];
const adminSections: AdminSection[] = [];

export function registerPermissionCategory(category: PermissionCategory): void {
  if (!permissionCategories.some((c) => c.key === category.key)) {
    permissionCategories.push(category);
  }
}

export function getPermissionCategories(): PermissionCategory[] {
  return permissionCategories;
}

export function getPermissionKeys(): string[] {
  const permissionKeyService = new PermissionKeyService();

  return permissionCategories.flatMap((category) =>
    category.actions.map((action) => permissionKeyService.getPermissionKey(category, action)),
  );
}

export function registerAdminSection(section: AdminSection): void {
  if (!adminSections.some((s) => s.id === section.id)) {
    adminSections.push(section);
  }
}

export function getAdminSections(): AdminSection[] {
  return adminSections;
}

export function getAdminSectionPermissions(): string[] {
  return adminSections.map((s) => s.permission);
}

export function isAdmin(user: User | null | undefined): boolean {
  return accessService.hasAnyPermission(user, getAdminSectionPermissions());
}

export function resetPermissionRegistries(): void {
  permissionCategories.splice(0);
  adminSections.splice(0);
}

export function registerUserModule(): void {
  fieldTypeRegistry.register('user', {
    interpreter: new UserFieldTypeInterpreter(),
    filterWidget: UserSelectFilter,
  });
  registerPermissionCategory(USER_PERMISSION_CATEGORY);
  registerPermissionCategory(USER_GROUP_PERMISSION_CATEGORY);
  registerAdminSection(GROUPS_ADMIN_SECTION);
  registerMenuSection(ADMINISTRATION_MENU_SECTION);
  registerMenuItem(USERS_MENU_ITEM);
  registerMenuContribution({
    id: 'user.groups',
    apply: (actor) => {
      const user = actor === null || actor === undefined ? null : (actor as User);
      if (!accessService.hasAnyPermission(user, ['user_group.view'])) {
        return;
      }
      registerMenuItem(GROUPS_MENU_ITEM);
    },
  });
}
