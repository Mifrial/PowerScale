import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameScenePhaseAction } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePhaseAction';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import {
  GAME_SCENE_STATUS_LABELS,
  gameSceneStatusOf,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_STATUS_LABELS';
import type { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';

/** Права, подписи и переходы фаз игровой сцены по её состоянию. */
export class GameScenePlayStateService {
  constructor(private readonly roster: GameScenePlayRosterService) {}

  /** Редактирование доступно только ведущему. */
  canEdit(state: GameSceneState | null): boolean {
    return state?.canEdit === true;
  }

  /** Геометрию правим в любой фазе, кроме завершённой. */
  canEditGeometry(state: GameSceneState | null): boolean {
    return this.canEdit(state) && state?.status !== 'finished';
  }

  /** Участников в просмотре ведёт ведущий, начиная с расстановки. */
  canManageParticipants(state: GameSceneState | null): boolean {
    return this.canEdit(state) && (state?.status === 'preparing' || state?.status === 'active');
  }

  /** Зона расстановки нужна только в черновике и подготовке. */
  showDeployZones(state: GameSceneState | null): boolean {
    return state !== null && (state.status === 'draft' || state.status === 'preparing');
  }

  /** Текущей можно сделать только готовую сцену, которая ещё не текущая. */
  canSetCurrent(state: GameSceneState | null): boolean {
    return (
      this.canEdit(state) &&
      state !== null &&
      !state.isCurrent &&
      (state.status === 'preparing' || state.status === 'active')
    );
  }

  /** Готовность сцены, а не её фаза. */
  statusLabel(state: GameSceneState | null): string {
    return state === null ? '' : GAME_SCENE_STATUS_LABELS[gameSceneStatusOf(state.status)];
  }

  /** Готовые сцены выделяются цветом primary, черновики — обычным. */
  statusColor(state: GameSceneState | null): string {
    return state !== null && gameSceneStatusOf(state.status) === 'ready' ? 'primary' : 'info';
  }

  /** Подпись текущей фазы. */
  phaseLabel(state: GameSceneState | null): string {
    return state === null ? '' : GAME_SCENE_PHASE_LABELS[state.status];
  }

  /** Переходы фаз, доступные ведущему в текущей фазе. */
  phaseActions(state: GameSceneState | null): GameScenePhaseAction[] {
    if (!this.canEdit(state) || state === null) return [];
    if (state.status === 'draft') return [{ phase: 'preparing', label: 'К расстановке' }];
    if (state.status === 'preparing') {
      return [
        { phase: 'draft', label: 'В черновик' },
        { phase: 'active', label: 'Начать сцену', color: 'primary' },
      ];
    }
    if (state.status === 'active') return [{ phase: 'finished', label: 'Завершить', color: 'error' }];
    if (state.status === 'finished') {
      return [{ phase: 'preparing', label: 'Перезапустить сцену', color: 'primary' }];
    }

    return [];
  }

  /** Предупреждения перед расстановкой: без зоны игрок не встанет, НПС должны стоять. */
  phaseWarnings(
    elements: readonly SceneElement[],
    pieces: readonly GamePiece[],
    characterNames: ReadonlyMap<number, string>,
  ): string[] {
    const warnings: string[] = [];
    if (!elements.some((element) => element.kind === 'deploy_zone')) {
      warnings.push('Нет зоны расстановки: игроки не смогут поставить персонажей.');
    }
    const unplacedNpc = pieces.filter((piece) => piece.pieceKind === 'npc' && !piece.isPlaced);
    if (unplacedNpc.length > 0) {
      warnings.push(
        `Не размещены НПС: ${unplacedNpc.map((piece) => this.roster.nameOf(piece, characterNames)).join(', ')}.`,
      );
    }

    return warnings;
  }
}
