import type { ThemeResolutionSources } from '@/modules/Core/UI/Dto/Theme/ThemeResolutionSources';

/**
 * Разрешает тему страницы по четырём уровням канона: явная тема страницы,
 * тема пользователя по умолчанию, встроенный дефолт страницы, глобальный дефолт.
 */
export class ThemeResolver {
  resolve(routeName: string | undefined, sources: ThemeResolutionSources): string {
    if (routeName && sources.userPageThemes[routeName]) {
      return sources.userPageThemes[routeName];
    }
    if (sources.userDefaultRef) {
      return sources.userDefaultRef;
    }
    if (routeName && sources.builtInPageDefaults[routeName]) {
      return sources.builtInPageDefaults[routeName];
    }

    return sources.globalDefaultRef;
  }
}
