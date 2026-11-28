import type { Router } from 'vue-router';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import { SCENE_TOOLS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_TOOLS';
import { GAME_SCENE_TOOLS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_TOOLS';
import { getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';

/** Документ игровой сцены для общего редактора. */
export class GameSceneEditorDocument implements SceneEditorDocument {
  readonly tools = [...SCENE_TOOLS, ...GAME_SCENE_TOOLS];

  /** Куда сообщать о поставленной фигуре: страница обновляет актёров. */
  onPieceChanged: ((piece: GamePiece) => void) | null = null;

  private gameId: number | null = null;
  private pendingNpcId: number | null = null;

  constructor(
    private readonly sceneId: number,
    private readonly router: Router,
  ) {}

  /** Выбирает НПС для следующей постановки инструментом `piece-npc`. */
  setPendingNpc(npcId: number | null): void {
    this.pendingNpcId = npcId;
  }

  /**
   * Ставит НПС в точку клика.
   *
   * Сначала фигура добавляется в сцену, затем двигается: так сервер сам
   * проверяет границы поля, препятствия и другие фигуры. Если точка занята,
   * неразмещённую фигуру убираем, чтобы не оставлять мусор.
   */
  async placeToolPoint(tool: SceneTool, point: ScenePoint, boardId: number): Promise<void> {
    if (tool !== 'piece-npc') return;
    if (this.pendingNpcId === null) {
      throw new Error('Сначала выберите НПС в панели');
    }

    const api = getGameSceneApi();
    const state = await api.getState(this.sceneId);
    const added = await api.addPiece({
      sceneId: this.sceneId,
      expectedStateVersion: state.stateVersion,
      pieceKind: 'npc',
      npcId: this.pendingNpcId,
    });
    try {
      const moved = await api.movePiece({
        pieceId: added.piece.id,
        expectedPieceVersion: added.piece.version,
        boardId,
        x: point[0],
        y: point[1],
      });
      this.onPieceChanged?.(moved.piece);
    } catch (exception) {
      await api
        .removePiece({ pieceId: added.piece.id, expectedStateVersion: added.stateVersion })
        .catch(() => undefined);
      throw exception;
    }
  }

  async load(): Promise<SceneDetail> {
    if (!Number.isFinite(this.sceneId) || this.sceneId <= 0) {
      throw new Error('Некорректный id сцены');
    }

    const geometry = await getGameSceneApi().getGeometry(this.sceneId);
    if (!geometry.canEdit) {
      throw new Error('Нет прав на редактирование сцены');
    }
    if (geometry.status !== 'draft') {
      throw new Error('Редактор доступен только в черновике сцены');
    }

    this.gameId = geometry.gameId;

    return new GameSceneMapper().toDetail(geometry);
  }

  async saveGeometry(id: number, expectedVersion: number, snapshot: SceneSaveSnapshot): Promise<SceneDetail> {
    await getGameSceneApi().save({ sceneId: id, expectedGeometryVersion: expectedVersion, scene: snapshot });
    const geometry = await getGameSceneApi().getGeometry(id);
    this.gameId = geometry.gameId;

    return new GameSceneMapper().toDetail(geometry);
  }

  async archive(): Promise<void> {
    if (this.gameId === null) {
      await this.router.push({ name: 'Games' });

      return;
    }

    await this.router.push({
      name: 'GameSceneDetail',
      params: { id: this.gameId, sceneId: this.sceneId },
    });
  }
}
