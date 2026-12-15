import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameSceneMoveTarget } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMoveTarget';
import type { SceneActor } from '@/modules/Roleplay/Scene/Dto/SceneActor';
import type { SceneActorAura } from '@/modules/Roleplay/Scene/Dto/SceneActorAura';
import type { SceneActorCaption } from '@/modules/Roleplay/Scene/Dto/SceneActorCaption';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneWaypoint } from '@/modules/Roleplay/Scene/Dto/SceneWaypoint';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import type { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';
import type { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/** Проекция игровой сцены в модель общего рендерера и список акторов. */
export class GameScenePlayModelService {
  private readonly units = new SceneUnits();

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
    targetFacing: number | null = null,
    pieceFacingPreview: { pieceId: number; facing: number } | null = null,
    captions: ReadonlyMap<number, SceneActorCaption> = new Map(),
    auras: ReadonlyMap<number, SceneActorAura> = new Map(),
    hoverTarget: GameSceneMoveTarget | null = null,
    hoverPiece: GamePiece | null = null,
  ): SceneActor[] {
    const list: SceneActor[] = this.mapper
      .toActors(pieces.map((piece) => this.roster.withDisplayName(piece, characterNames)))
      .map((actor) => {
        const preview = dragPreview[actor.id];
        const facing = pieceFacingPreview?.pieceId === actor.id ? pieceFacingPreview.facing : actor.facing;

        return {
          ...actor,
          facing,
          caption: captions.get(actor.id),
          aura: auras.get(actor.id),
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
      list.push(this.marker(-1, moveTarget, targetFacing, selectedPiece));
    }
    // Призрак под курсором не дублирует уже поставленный маркер той же точки.
    if (hoverTarget !== null && !this.sameMarker(moveTarget, hoverTarget)) {
      list.push(this.marker(-2, hoverTarget, targetFacing, hoverPiece ?? selectedPiece));
    }

    return list;
  }

  /** Маркер точки хода: призрак силуэта с кольцом цели. */
  private marker(id: number, target: GameSceneMoveTarget, facing: number | null, piece: GamePiece | null): SceneActor {
    return {
      id,
      boardId: target.boardId,
      x: target.x,
      y: target.y,
      facing: facing ?? 0,
      radius: piece?.radius ?? 16,
      tint: 0xfacc15,
      label: '',
      ghost: true,
      target: true,
      invalid: target.invalid,
      level: target.surfaceLevel,
    };
  }

  /** Совпадают ли маркеры по полю, точке и уровню. */
  private sameMarker(first: GameSceneMoveTarget | null, second: GameSceneMoveTarget): boolean {
    return (
      first !== null &&
      first.boardId === second.boardId &&
      first.x === second.x &&
      first.y === second.y &&
      first.surfaceLevel === second.surfaceLevel
    );
  }

  /** Фигуры, которые можно тянуть: только размещённые и подвижные. */
  draggablePieceIds(pieces: readonly GamePiece[]): number[] {
    return pieces.filter((piece) => piece.canMove && piece.isPlaced).map((piece) => piece.id);
  }

  /** Ходимые крыши активного поля: их видимость решает окклюзию верхнего этажа. */
  roofElements(geometry: GameSceneGeometry | null, activeBoardId: number | null): SceneElement[] {
    return activeBoardId === null ? [] : this.surfaces.roofs(geometry?.elements ?? [], activeBoardId);
  }

  /**
   * Маркеры шагов плана: только действия с движением.
   *
   * Поворот на месте оставляет фигуру в той же точке — отдельный маркер там
   * только перекрыл бы предыдущий. Номер считается по видимым маркерам.
   */
  waypoints(plan: SceneMovementPlan | null, resolution: number): SceneWaypoint[] {
    if (plan === null) return [];
    const list: SceneWaypoint[] = [];
    for (const step of plan.steps) {
      if (step.distanceUnits <= 0) continue;
      const index = list.length + 1;
      const distance = this.units.formatDecimal(this.units.toIpari(step.distanceUnits, resolution));
      list.push({
        id: step.index,
        boardId: step.to.boardId,
        x: step.to.x,
        y: step.to.y,
        level: step.to.surfaceLevel,
        index,
        totalOd: step.cumulativeOd,
        label: `${index} · ${step.name} · итого ${step.cumulativeOd} ОД · ${distance} ипари`,
        state: step.boundary === 'turn-end' ? 'turn-end' : step.turn > 0 ? 'beyond-turn' : 'normal',
      });
    }

    return list;
  }
}
