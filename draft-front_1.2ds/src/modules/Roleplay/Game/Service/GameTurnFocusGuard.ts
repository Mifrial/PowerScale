import type { GameActiveTurn } from '@/modules/Roleplay/Game/Dto/GameActiveTurn';

/**
 * Подписи хода и фокуса сцены.
 *
 * Оболочка сравнивает подписи, а не объекты: `activeTurn` — computed, и на
 * каждое чтение создаёт новый объект. Хранит последнюю подпись не сервис, а
 * оболочка: класс остаётся stateless.
 */
export class GameTurnFocusGuard {
  /** Ход: бой (или игра в mock), раунд, индекс и ключ участника. */
  turnSignature(turn: GameActiveTurn | null, gameId: number): string | null {
    if (turn === null) return null;

    return `${turn.battleId ?? gameId}|${turn.round}|${turn.activeIndex}|${turn.key}`;
  }

  /** Фокус: ход плюс сцена — на новую сцену нужна ровно одна попытка. */
  focusSignature(turn: GameActiveTurn | null, gameId: number, sceneId: number | null): string | null {
    const turnSignature = this.turnSignature(turn, gameId);
    if (turnSignature === null || sceneId === null) return null;

    return `${turnSignature}|${sceneId}`;
  }

  /** FALSE, если хода нет: отсутствие хода не требует фокуса. */
  isNew(previous: string | null, current: string | null): boolean {
    if (current === null) return false;

    return previous !== current;
  }
}
