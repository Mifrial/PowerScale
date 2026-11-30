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
    if (piece.rosterId == null) return null;
    if (piece.pieceKind === 'character') return { kind: 'character', id: piece.rosterId };
    if (piece.pieceKind === 'npc') return { kind: 'npc', id: piece.rosterId };

    return null;
  }

  /** Пары всех фигур, у которых они есть. */
  rosterEntries(pieces: readonly GamePiece[]): GameSceneRosterEntry[] {
    return pieces
      .map((piece) => this.entryOfPiece(piece))
      .filter((entry): entry is GameSceneRosterEntry => entry !== null);
  }

  /** Добавляет новые пары, не теряя уже стоящих на карте. */
  addEntries(
    current: readonly GameSceneRosterEntry[],
    incoming: readonly GameSceneRosterEntry[],
  ): GameSceneRosterEntry[] {
    const seen = new Set(current.map((entry) => `${entry.kind}:${entry.id}`));

    return [...current, ...incoming.filter((entry) => !seen.has(`${entry.kind}:${entry.id}`))];
  }
}
