import type { NewUserTheme } from '@/modules/Core/UI/Dto/Theme/NewUserTheme';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';

/** Контракт действий тем аккаунта: семь методов Core/Theme. */
export interface IThemeApi {
  getState(signal?: AbortSignal): Promise<ThemeAccountState>;
  createTheme(data: NewUserTheme, signal?: AbortSignal): Promise<UserTheme>;
  updateTheme(themeId: number, patch: UserThemePatch, signal?: AbortSignal): Promise<UserTheme>;
  deleteTheme(themeId: number, signal?: AbortSignal): Promise<void>;
  setDefaultTheme(themeRef: string | null, signal?: AbortSignal): Promise<void>;
  setPageTheme(pageKey: string, themeRef: string, signal?: AbortSignal): Promise<void>;
  clearPageTheme(pageKey: string, signal?: AbortSignal): Promise<void>;
}
