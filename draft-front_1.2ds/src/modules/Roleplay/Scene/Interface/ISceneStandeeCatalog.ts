import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';

/**
 * Источник каталога наборов для сцены.
 *
 * Сцена не знает прикладной модуль-донор: данные подставляет реестр, а
 * отсутствие каталога означает силуэт вместо кадра.
 */
export interface ISceneStandeeCatalog {
  /** Набор по коду; null — набора нет или он отключён. */
  pack(code: string): SceneStandeePack | null;
  /** Догружает каталог перед загрузкой текстур. */
  prepare(): Promise<void>;
}
