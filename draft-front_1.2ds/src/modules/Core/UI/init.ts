import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import type { MenuContribution } from '@/modules/Core/UI/Interface/Navigation/MenuContribution';
import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import type { MenuSection } from '@/modules/Core/UI/Dto/Navigation/MenuSection';
import type { MenuTreeNode } from '@/modules/Core/UI/Dto/Navigation/MenuTreeNode';
import type { PageRouteRecord } from '@/modules/Core/UI/Dto/Theme/PageRouteRecord';
import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import { menuRegistry } from '@/modules/Core/UI/Service/Instance/menuRegistry';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';

const THEME_API_SERVICE_CODE = 'Core.UI.Service.ThemeApi';

export function registerMenuSection(menuSection: MenuSection): void {
  menuRegistry.registerMenuSection(menuSection);
}

export function registerMenuItem(menuItem: MenuItem): void {
  menuRegistry.registerMenuItem(menuItem);
}

export function registerMenuContribution(contribution: MenuContribution): void {
  menuRegistry.registerMenuContribution(contribution);
}

export function applyMenuContributions(actor: unknown): void {
  menuRegistry.applyMenuContributions(actor);
}

export function getMenuTree(): MenuTreeNode[] {
  return menuRegistry.getMenuTree();
}

export function resetMenuRegistry(): void {
  menuRegistry.resetMenuRegistry();
}

export function assertMenuTree(): void {
  menuRegistry.assertMenuTree();
}

export function registerThemeApi(api: IThemeApi): void {
  serviceLocator.set(THEME_API_SERVICE_CODE, api);
}

export function getThemeApi(): IThemeApi {
  return serviceLocator.get(THEME_API_SERVICE_CODE);
}

export function registerPageThemeRoutes(records: readonly PageRouteRecord[]): void {
  pageThemeRegistry.register(records);
}

export { useAppTheme } from '@/modules/Core/UI/Composables/useAppTheme';
export { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
