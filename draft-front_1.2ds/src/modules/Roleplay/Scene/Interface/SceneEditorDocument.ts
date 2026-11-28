import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';

/**
 * Источник геометрии для общего редактора сцены.
 *
 * Локация реализует контракт через `scene.*`; игровая сцена позже — через
 * `game.scene*`. Оболочка редактора не знает, какой документ перед ней.
 */
export interface SceneEditorDocument {
  /** Инструменты, доступные документу. */
  readonly tools: readonly SceneToolDefinition[];
  /** Загружает снимок; отсутствие прав — исключение. */
  load(): Promise<SceneDetail>;
  /** Сохраняет геометрию с optimistic-версией. */
  saveGeometry(id: number, expectedVersion: number, snapshot: SceneSaveSnapshot): Promise<SceneDetail>;
  /** Архивирует документ и уводит со страницы. */
  archive(): Promise<void>;
}
