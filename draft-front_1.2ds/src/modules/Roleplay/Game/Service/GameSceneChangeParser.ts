import type { GameSceneChange } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChange';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

const PHASES: GameScenePhase[] = ['draft', 'preparing', 'active', 'finished'];

/** Разбирает дескриптор SSE-события сцены, не доверяя форме кадра. */
export class GameSceneChangeParser {
  parse(keys: unknown): GameSceneChange | null {
    if (!Array.isArray(keys) || keys.length === 0) return null;
    const descriptor = keys[0];
    if (typeof descriptor !== 'object' || descriptor === null) return null;

    const values = descriptor as Record<string, unknown>;
    const changed = values.changed;
    if (typeof changed !== 'object' || changed === null) return null;

    const sections = changed as Record<string, unknown>;
    const sceneId = values.sceneId;
    const geometryVersion = values.geometryVersion;
    const stateVersion = values.stateVersion;
    const phase = values.phase;
    if (
      typeof sceneId !== 'number' ||
      typeof geometryVersion !== 'number' ||
      typeof stateVersion !== 'number' ||
      typeof phase !== 'string' ||
      !PHASES.includes(phase as GameScenePhase)
    ) {
      return null;
    }

    return {
      sceneId,
      geometryVersion,
      stateVersion,
      phase: phase as GameScenePhase,
      changed: {
        pieces: this.ids(sections.pieces),
        removed: this.ids(sections.removed),
        geometry: sections.geometry === true,
        phase: sections.phase === true,
        roster: sections.roster === true,
        current: sections.current === true,
        policy: sections.policy === true,
        fog: sections.fog === true,
      },
    };
  }

  private ids(value: unknown): number[] {
    if (!Array.isArray(value)) return [];

    return value.filter((id): id is number => typeof id === 'number');
  }
}
