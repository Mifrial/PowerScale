import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameSceneMoveTarget } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMoveTarget';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import type { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';
import type { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';

/** Проекция игровой сцены в модель общего рендерера и список акторов. */
export class GameScenePlayModelService {
  constructor(
    private readonly mapper: GameSceneMapper,
    private readonly roster: GameScenePlayRosterService,
    private readonly surfaces: GameSceneSurfaceService,
  ) {}

  /** Модель просмотра: маркеры всегда скрыты, зоны расстановки — по фазе. */
  model(geometry: GameSceneGeometry | null, activeBoardId: number | null, showDeployZones: boolean): SceneRenderModel {
    return {
      activeBoardId: activeBoardId ?? 0,
      resolution: geometry?.resolution ?? 64,
      boards: geometry?.boards ?? [],
      elements: (geometry?.elements ?? []).filter(
        (element) => element.kind !== 'marker' && (element.kind !== 'deploy_zone' || showDeployZones),
      ),
      enclosures: geometry?.enclosures ?? [],
      gridOnTop: geometry?.battlegroundPolicy === 'freeform',
      showGrid: geometry?.showGrid,
      snapToGrid: geometry?.snapToGrid,
      selection: [],
      mode: 'play',
    };
  }

  /** Освещение и погода приходят из геометрии сцены. */
  sceneStyle(geometry: GameSceneGeometry | null): SceneStyle {
    return {
      lighting: geometry?.lighting ?? 'day',
      weather: geometry?.weather ?? 'none',
    };
  }

  /** Акторы с подписями, предпросмотром перетаскивания и маркером точки. */
  actors(
    pieces: readonly GamePiece[],
    characterNames: ReadonlyMap<number, string>,
    dragPreview: Readonly<Record<number, { x: number; y: number; boardId?: number; invalid?: boolean }>>,
    selectedPieceId: number | null,
    selectedPiece: GamePiece | null,
    moveTarget: GameSceneMoveTarget | null,
    moveLabel: string | null = null,
  ): SceneActor[] {
    const list: SceneActor[] = this.mapper
      .toActors(pieces.map((piece) => this.roster.withDisplayName(piece, characterNames)))
      .map((actor) => {
        const preview = dragPreview[actor.id];

        return {
          ...actor,
          ...(preview === undefined
            ? {}
            : {
                x: preview.x,
                y: preview.y,
                ...(preview.boardId === undefined ? {} : { boardId: preview.boardId }),
                invalid: preview.invalid,
              }),
          selected: actor.id === selectedPieceId,
        };
      });
    if (moveTarget !== null) {
      list.push({
        id: -1,
        boardId: moveTarget.boardId,
        x: moveTarget.x,
        y: moveTarget.y,
        facing: 0,
        radius: selectedPiece?.radius ?? 16,
        tint: 0xfacc15,
        label: moveLabel ?? '',
        ghost: true,
        target: true,
        invalid: moveTarget.invalid,
        level: moveTarget.surfaceLevel,
      });
    }

    return list;
  }

  /** Фигуры, которые можно тянуть: только размещённые и подвижные. */
  draggablePieceIds(pieces: readonly GamePiece[]): number[] {
    return pieces.filter((piece) => piece.canMove && piece.isPlaced).map((piece) => piece.id);
  }

  /** Ходимые крыши активного поля: их видимость решает окклюзию верхнего этажа. */
  roofElements(geometry: GameSceneGeometry | null, activeBoardId: number | null): SceneElement[] {
    return activeBoardId === null ? [] : this.surfaces.roofs(geometry?.elements ?? [], activeBoardId);
  }
}
