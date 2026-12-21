import { computed } from 'vue';
import { useTheme } from 'vuetify';
import type { ThemePageState } from '@/modules/Core/UI/Dto/Theme/ThemePageState';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { themeRegistry } from '@/modules/Core/UI/Service/Instance/themeRegistry';

export function useAppTheme(theme: ThemeApplyPort = useTheme()) {
  const activeRef = computed(() => theme.name.value);
  const activeTheme = computed(() => themeRegistry.get(activeRef.value));
  const themes = computed(() => themeManager.listThemes());

  function applyTheme(ref: string, scope?: ThemeStorageScope): void {
    themeManager.selectTheme(theme, ref, scope);
  }

  function applyForRoute(routeName?: string, pageState?: ThemePageState): void {
    themeManager.applyForRoute(theme, routeName, pageState);
  }

  return { activeRef, activeTheme, themes, applyTheme, applyForRoute };
}
