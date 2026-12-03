import type { GameSceneMovementPendingRecord } from '@/modules/Roleplay/Game/Dto/Scene/Movement/GameSceneMovementPendingRecord';

/**
 * Остаток проверяемого движения в `sessionStorage`.
 *
 * Сервер держит процесс движения открытым между ходами, а маршрут живёт на
 * клиенте. Перезагрузка страницы раньше теряла остаток и оставляла процесс
 * без продолжения; запись восстанавливает его в той же вкладке.
 */
export class GameSceneMovementPendingStore {
  private key(gameId: number, sceneId: number): string {
    return `powerScale.sceneMovement.${gameId}.${sceneId}`;
  }

  save(gameId: number, sceneId: number, record: GameSceneMovementPendingRecord): void {
    if (typeof sessionStorage === 'undefined') return;
    try {
      sessionStorage.setItem(this.key(gameId, sceneId), JSON.stringify(record));
    } catch {
      // Приватный режим или переполнение: движение продолжит работать без
      // восстановления после перезагрузки.
    }
  }

  load(gameId: number, sceneId: number): GameSceneMovementPendingRecord | null {
    if (typeof sessionStorage === 'undefined') return null;
    const raw = sessionStorage.getItem(this.key(gameId, sceneId));
    if (raw === null) return null;
    try {
      const parsed: unknown = JSON.parse(raw);
      if (!this.isRecord(parsed)) {
        this.clear(gameId, sceneId);

        return null;
      }

      return parsed;
    } catch {
      this.clear(gameId, sceneId);

      return null;
    }
  }

  clear(gameId: number, sceneId: number): void {
    if (typeof sessionStorage === 'undefined') return;
    sessionStorage.removeItem(this.key(gameId, sceneId));
  }

  /** Минимальная проверка формы: запись пишем только сами. */
  private isRecord(value: unknown): value is GameSceneMovementPendingRecord {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return false;
    const record = value as Record<string, unknown>;
    const pending = record.pending;
    const target = record.target;
    if (pending === null || typeof pending !== 'object' || Array.isArray(pending)) return false;
    if (target === null || typeof target !== 'object' || Array.isArray(target)) return false;
    const plan = (pending as Record<string, unknown>).plan;

    return plan !== null && typeof plan === 'object' && Array.isArray((plan as Record<string, unknown>).steps);
  }
}
