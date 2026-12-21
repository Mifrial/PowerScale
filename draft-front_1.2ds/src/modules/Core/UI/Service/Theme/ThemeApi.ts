import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import type { NewUserTheme } from '@/modules/Core/UI/Dto/Theme/NewUserTheme';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import { themeAccountMapper } from '@/modules/Core/UI/Service/Instance/themeAccountMapper';

/**
 * HTTP-транспорт тем аккаунта: семь действий Core/Theme поверх action-конверта.
 */
export class ThemeApi implements IThemeApi {
  constructor(private readonly engine: Engine) {}

  async getState(signal?: AbortSignal): Promise<ThemeAccountState> {
    const res = await this.engine.runAction<unknown>('theme.getState', undefined, signal);

    return themeAccountMapper.normalizeState(this.requireData(res, 'Не удалось загрузить темы'));
  }

  async createTheme(data: NewUserTheme, signal?: AbortSignal): Promise<UserTheme> {
    const res = await this.engine.runAction<unknown>('theme.create', { title: data.title, seeds: data.seeds }, signal);

    return themeAccountMapper.normalizeTheme(this.requireData(res, 'Не удалось создать тему'));
  }

  async updateTheme(themeId: number, patch: UserThemePatch, signal?: AbortSignal): Promise<UserTheme> {
    const payload: { themeId: number; title?: string; seeds?: ThemeSeeds } = { themeId };
    if (patch.title !== undefined) {
      payload.title = patch.title;
    }
    if (patch.seeds !== undefined) {
      payload.seeds = patch.seeds;
    }
    const res = await this.engine.runAction<unknown>('theme.update', payload, signal);

    return themeAccountMapper.normalizeTheme(this.requireData(res, 'Не удалось сохранить тему'));
  }

  async deleteTheme(themeId: number, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction('theme.delete', { themeId }, signal);
    this.requireSuccess(res, 'Не удалось удалить тему');
  }

  async setDefaultTheme(themeRef: string | null, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction('theme.setDefault', { themeRef }, signal);
    this.requireSuccess(res, 'Не удалось сохранить тему по умолчанию');
  }

  async setPageTheme(pageKey: string, themeRef: string, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction('theme.setPageTheme', { pageKey, themeRef }, signal);
    this.requireSuccess(res, 'Не удалось сохранить тему страницы');
  }

  async clearPageTheme(pageKey: string, signal?: AbortSignal): Promise<void> {
    const res = await this.engine.runAction('theme.clearPageTheme', { pageKey }, signal);
    this.requireSuccess(res, 'Не удалось снять тему страницы');
  }

  private requireData<T>(response: ActionResponse<T>, fallbackMessage: string): T {
    if (response.success && response.data !== null && response.data !== undefined) {
      return response.data;
    }

    throw this.toApiError(response, fallbackMessage);
  }

  private requireSuccess(response: ActionResponse, fallbackMessage: string): void {
    if (!response.success) {
      throw this.toApiError(response, fallbackMessage);
    }
  }

  private toApiError(response: ActionResponse, fallbackMessage: string): ThemeApiError {
    const error = response.error;

    return new ThemeApiError(error?.code ?? 'INTERNAL', error?.message ?? fallbackMessage, error?.details);
  }
}
