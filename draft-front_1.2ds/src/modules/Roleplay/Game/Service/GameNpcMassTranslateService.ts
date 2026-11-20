import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { NPC_MASS_TRANSLATE_BATCH_SIZE } from '@/modules/Roleplay/Game/Constant/Npc/NPC_MASS_TRANSLATE_BATCH_SIZE';

/** Цикл батчей массового перевода НПС вне компонента. */
export class GameNpcMassTranslateService {
  /** Гоняет батчи до `done`, аккумулируя счётчики и фиксируя первый `total`. */
  async runAll(
    gameId: number,
    onProgress: (progress: NpcMassTranslateBatch) => void,
    signal?: AbortSignal,
    api: IGameApi = getGameApi(),
  ): Promise<NpcMassTranslateBatch> {
    const progress = this.emptyBatch();
    let cursor = 0;
    let first = true;
    for (;;) {
      const batch = await api.translateNpcs(gameId, cursor, NPC_MASS_TRANSLATE_BATCH_SIZE, signal);
      if (!batch.done && batch.nextCursorNpcId <= cursor) {
        throw new Error('Mass translate cursor did not advance');
      }
      if (first) {
        progress.total = batch.total;
        first = false;
      }
      this.add(progress, batch);
      cursor = batch.nextCursorNpcId;
      onProgress({ ...progress });
      if (batch.done) return progress;
    }
  }

  private emptyBatch(): NpcMassTranslateBatch {
    return {
      processed: 0,
      translated: 0,
      unchanged: 0,
      changed: 0,
      total: 0,
      nextCursorNpcId: 0,
      done: false,
      skipped: [],
    };
  }

  private add(progress: NpcMassTranslateBatch, batch: NpcMassTranslateBatch): void {
    progress.processed += batch.processed;
    progress.translated += batch.translated;
    progress.unchanged += batch.unchanged;
    progress.changed += batch.changed;
    progress.nextCursorNpcId = batch.nextCursorNpcId;
    progress.done = batch.done;
    progress.skipped.push(...batch.skipped);
  }
}
