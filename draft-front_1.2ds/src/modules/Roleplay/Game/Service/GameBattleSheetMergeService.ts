import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameBattleSheet } from '@/modules/Roleplay/Game/Dto/GameBattleSheet';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';

/**
 * Сливает ответ game.getBattleSheets с уже показанными листами.
 *
 * Сравнивает строки по содержимому, а не по `actualVersion`: состояния и эффекты
 * заклинаний домешиваются при чтении листа и не меняют версию документа персонажа.
 * Неизменившиеся строки сохраняют ссылку на `CharacterVersion`, поэтому обзоры и
 * карточки остальных участников не пересобираются.
 */
export class GameBattleSheetMergeService {
  /**
   * Возвращает новые карты листов и проекций; `isChanged` false — можно оставить
   * текущие объекты без замены.
   */
  merge(
    previous: {
      liveSheets: Record<string, CharacterVersion>;
      runtimeByKey: Record<CombatEntityKey, GameRuntimeEntityProjection>;
      fingerprints: ReadonlyMap<string, string>;
    },
    payload: GameBattleSheets,
    context: { isReuseAllowed: boolean },
    convertRow: (row: GameBattleSheet) => CharacterVersion | null,
  ): {
    liveSheets: Record<string, CharacterVersion>;
    runtimeByKey: Record<CombatEntityKey, GameRuntimeEntityProjection>;
    fingerprints: Map<string, string>;
    appliedSheets: { key: CombatEntityKey; actualVersion: number }[];
    isChanged: boolean;
  } {
    const liveSheets = { ...previous.liveSheets };
    const runtimeByKey = { ...previous.runtimeByKey };
    const fingerprints = new Map<string, string>();
    const appliedSheets: { key: CombatEntityKey; actualVersion: number }[] = [];
    let isChanged = false;

    for (const row of payload.sheets) {
      const key = `${row.type}:${row.id}` as CombatEntityKey;
      const fingerprint = JSON.stringify(row);
      const currentProjection = previous.runtimeByKey[key];
      const canReuse =
        context.isReuseAllowed &&
        currentProjection?.projectionLevel === 'full' &&
        previous.liveSheets[key] !== undefined &&
        previous.fingerprints.get(key) === fingerprint;

      if (canReuse) {
        fingerprints.set(key, fingerprint);
        appliedSheets.push({ key, actualVersion: row.actualVersion });
        continue;
      }

      let version: CharacterVersion | null;
      try {
        version = convertRow(row);
      } catch {
        version = null;
      }
      if (version === null) continue;

      liveSheets[key] = version;
      runtimeByKey[key] = {
        entityKey: key,
        kind: row.type,
        id: row.id,
        actualVersion: row.actualVersion,
        actualSpaceCode: null,
        actualRulesRevision: row.rulesRevision ?? null,
        source: row.type === 'npc' ? 'npcActual' : 'characterActual',
        summary: { name: row.name, shortDescription: null },
        projectionLevel: 'full',
        version,
        visibleSections: [],
      };
      fingerprints.set(key, fingerprint);
      appliedSheets.push({ key, actualVersion: row.actualVersion });
      isChanged = true;
    }

    return { liveSheets, runtimeByKey, fingerprints, appliedSheets, isChanged };
  }
}
