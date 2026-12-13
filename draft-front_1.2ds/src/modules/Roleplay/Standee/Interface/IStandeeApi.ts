import type { StandeeCreateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeCreateRequest';
import type { StandeeFrameWrite } from '@/modules/Roleplay/Standee/Dto/StandeeFrameWrite';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { StandeePage } from '@/modules/Roleplay/Standee/Dto/StandeePage';
import type { StandeePageQuery } from '@/modules/Roleplay/Standee/Dto/StandeePageQuery';
import type { StandeeUpdateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeUpdateRequest';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Транспорт каталога и админки наборов моделек. */
export interface IStandeeApi {
  /** Активные наборы для выбора и сцены. */
  list(signal?: AbortSignal): Promise<StandeePack[]>;
  /** Страница наборов для админки. */
  findPage(query: StandeePageQuery, signal?: AbortSignal): Promise<StandeePage>;
  /** Один набор для редактора. */
  get(id: number, signal?: AbortSignal): Promise<StandeePack>;
  /** Создаёт неактивный набор. */
  create(request: StandeeCreateRequest, signal?: AbortSignal): Promise<StandeePack>;
  /** Меняет набор и его геометрию. */
  update(id: number, patch: StandeeUpdateRequest, signal?: AbortSignal): Promise<StandeePack>;
  /** Привязывает готовый ассет к виду. */
  setFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { assetId: number },
    signal?: AbortSignal,
  ): Promise<StandeePack>;
  /** Создаёт или заменяет файл кадра. */
  replaceFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { filePublicId: string },
    signal?: AbortSignal,
  ): Promise<StandeePack>;
  /** Снимает или возвращает набор в выбор внешности. */
  setListed(packId: number, listed: boolean, signal?: AbortSignal): Promise<StandeePack>;
  /** Отключает набор, не удаляя строку. */
  disable(packId: number, signal?: AbortSignal): Promise<void>;
}
