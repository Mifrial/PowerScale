import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';

/** Состав игровой сцены: подписи фигур и пары для обратной записи ростра. */
export class GameScenePlayRosterService {
  /** Имя персонажа хранится в членстве игры, а подпись самой фигуры пустая. */
  withDisplayName(piece: GamePiece, characterNames: ReadonlyMap<number, string>): GamePiece {
    if (piece.pieceKind !== 'character' || piece.rosterId == null) return piece;
    const name = characterNames.get(piece.rosterId);
    if (name === undefined || name === '') return piece;

    return { ...piece, label: name };
  }

  /** Подпись фигуры в списках и предупреждениях. */
  nameOf(piece: GamePiece, characterNames: ReadonlyMap<number, string>): string {
    return this.withDisplayName(piece, characterNames).label || `#${piece.id}`;
  }

  /** Пара состава для записи: у персонажа — Character id, у НПС — NPC id. */
  entryOfPiece(piece: GamePiece): GameSceneRosterEntry | null {
    // У НПС actorId и есть id в составе; rosterId приходит только с отдельным
    // запросом состава, поэтому без него фигура не должна выпадать из пары.
    const id = piece.rosterId ?? (piece.pieceKind === 'npc' ? piece.actorId : null);
    if (id === null) return null;
    if (piece.pieceKind === 'character') return { kind: 'character', id };
    if (piece.pieceKind === 'npc') return { kind: 'npc', id };

    return null;
  }

  /** Пары всех фигур, у которых они есть. */
  rosterEntries(pieces: readonly GamePiece[]): GameSceneRosterEntry[] {
    return pieces
      .map((piece) => this.entryOfPiece(piece))
      .filter((entry): entry is GameSceneRosterEntry => entry !== null);
  }

  /**
   * Ключи боя по фигурам состава.
   *
   * Персонаж адресуется Character id (`rosterId`), а не строкой `game_character`;
   * НПС — тем же id, что и в составе сцены.
   */
  combatKeys(pieces: readonly GamePiece[]): CombatEntityKey[] {
    const keys = new Set<CombatEntityKey>();
    for (const piece of pieces) {
      if (piece.pieceKind !== 'character' && piece.pieceKind !== 'npc') continue;
      const id = piece.rosterId ?? (piece.pieceKind === 'npc' ? piece.actorId : null);
      if (typeof id !== 'number') continue;
      keys.add(`${piece.pieceKind}:${id}` as CombatEntityKey);
    }

    return [...keys];
  }

  /** Добавляет новые пары, не теряя уже стоящих на карте. */
  addEntries(
    current: readonly GameSceneRosterEntry[],
    incoming: readonly GameSceneRosterEntry[],
  ): GameSceneRosterEntry[] {
    const seen = new Set(current.map((entry) => `${entry.kind}:${entry.id}`));

    return [...current, ...incoming.filter((entry) => !seen.has(`${entry.kind}:${entry.id}`))];
  }

  /** Ключи состава, которых ещё нет в идущей шкале: только их добавляем и бросаем. */
  missingInScale(keys: readonly CombatEntityKey[], inScale: readonly CombatEntityKey[]): CombatEntityKey[] {
    const existing = new Set(inScale);

    return keys.filter((key) => !existing.has(key));
  }
}
