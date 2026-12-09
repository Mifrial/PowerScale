import { describe, expect, it, vi } from 'vitest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameBattleSheet } from '@/modules/Roleplay/Game/Dto/GameBattleSheet';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import { GameBattleSheetMergeService } from '@/modules/Roleplay/Game/Service/GameBattleSheetMergeService';

const KEY = 'character:1' as CombatEntityKey;

function row(states: unknown[] = []): GameBattleSheet {
  return {
    type: 'character',
    id: 1,
    name: 'Тест',
    actualVersion: 1,
    rulesRevision: 1,
    choices: {},
    sheet: { states },
  };
}

function payload(sheetRow: GameBattleSheet): GameBattleSheets {
  return { battleId: 1, characters: [], npcs: [], sheets: [sheetRow] };
}

function emptyPrevious(): {
  liveSheets: Record<string, CharacterVersion>;
  runtimeByKey: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  fingerprints: ReadonlyMap<string, string>;
} {
  return { liveSheets: {}, runtimeByKey: {}, fingerprints: new Map() };
}

function converter() {
  return vi.fn((sheetRow: GameBattleSheet) => ({ name: sheetRow.name }) as CharacterVersion);
}

describe('GameBattleSheetMergeService', () => {
  it('переиспользует неизменившуюся строку и сохраняет ссылку на версию', () => {
    const service = new GameBattleSheetMergeService();
    const convert = converter();
    const first = service.merge(emptyPrevious(), payload(row()), { isReuseAllowed: false }, convert);
    expect(convert).toHaveBeenCalledTimes(1);
    const version = first.liveSheets[KEY];
    expect(version).toBeDefined();

    convert.mockClear();
    const second = service.merge(
      { liveSheets: first.liveSheets, runtimeByKey: first.runtimeByKey, fingerprints: first.fingerprints },
      payload(row()),
      { isReuseAllowed: true },
      convert,
    );

    expect(convert).not.toHaveBeenCalled();
    expect(second.isChanged).toBe(false);
    expect(second.liveSheets[KEY]).toBe(version);
    expect(second.runtimeByKey[KEY]).toBe(first.runtimeByKey[KEY]);
    expect(second.appliedSheets).toEqual([{ key: KEY, actualVersion: 1 }]);
  });

  it('ловит изменение runtime-состояний при том же actualVersion', () => {
    const service = new GameBattleSheetMergeService();
    const convert = converter();
    const first = service.merge(emptyPrevious(), payload(row()), { isReuseAllowed: false }, convert);
    const version = first.liveSheets[KEY];

    convert.mockClear();
    const changed = service.merge(
      { liveSheets: first.liveSheets, runtimeByKey: first.runtimeByKey, fingerprints: first.fingerprints },
      payload(row([{ stateRuleCode: 'burning' }])),
      { isReuseAllowed: true },
      convert,
    );

    expect(convert).toHaveBeenCalledTimes(1);
    expect(changed.isChanged).toBe(true);
    expect(changed.liveSheets[KEY]).not.toBe(version);
  });

  it('пересобирает все строки, когда переиспользование запрещено', () => {
    const service = new GameBattleSheetMergeService();
    const convert = converter();
    const first = service.merge(emptyPrevious(), payload(row()), { isReuseAllowed: false }, convert);
    const version = first.liveSheets[KEY];

    convert.mockClear();
    const rebuilt = service.merge(
      { liveSheets: first.liveSheets, runtimeByKey: first.runtimeByKey, fingerprints: first.fingerprints },
      payload(row()),
      { isReuseAllowed: false },
      convert,
    );

    expect(convert).toHaveBeenCalledTimes(1);
    expect(rebuilt.isChanged).toBe(true);
    expect(rebuilt.liveSheets[KEY]).not.toBe(version);
  });

  it('не запоминает строку, если конверсия упала', () => {
    const service = new GameBattleSheetMergeService();
    const convert = vi.fn(() => {
      throw new Error('bad sheet');
    });

    const result = service.merge(emptyPrevious(), payload(row()), { isReuseAllowed: false }, convert);

    expect(result.isChanged).toBe(false);
    expect(result.appliedSheets).toEqual([]);
    expect(result.liveSheets[KEY]).toBeUndefined();
  });
});
