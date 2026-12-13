import type { ISceneStandeeCatalog } from '@/modules/Roleplay/Scene/Interface/ISceneStandeeCatalog';

/** Реестр источника каталога наборов: сцена не импортирует модуль-донор. */
export class SceneStandeeCatalogRegistry {
  private catalog: ISceneStandeeCatalog = {
    pack: () => null,
    prepare: async (): Promise<void> => undefined,
  };

  /** Подменяет источник каталога. */
  register(catalog: ISceneStandeeCatalog): void {
    this.catalog = catalog;
  }

  /** Текущий источник каталога. */
  get(): ISceneStandeeCatalog {
    return this.catalog;
  }

  /** Возвращает пустой источник: тесты и повторная сборка приложения. */
  reset(): void {
    this.catalog = {
      pack: () => null,
      prepare: async (): Promise<void> => undefined,
    };
  }
}
