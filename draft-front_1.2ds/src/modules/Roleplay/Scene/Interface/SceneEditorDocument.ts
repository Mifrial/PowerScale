import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';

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
  /**
   * Ставит игровую фигуру инструментом `target: 'piece'`.
   *
   * Необязателен: у локации таких инструментов нет. Ошибки документ
   * пробрасывает, редактор показывает их в общем снекбаре.
   */
  placeToolPoint?(tool: SceneTool, point: ScenePoint, boardId: number): Promise<void>;
}
