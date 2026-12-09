import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';

/**
 * Очередь событий, которым нужна сцена.
 *
 * Боевые диалоги не держат рендерер: они лишь сообщают, что правило
 * сработало. Сцена, если открыта, подписывается на очередь и сама решает,
 * где стоят фигуры и что играть.
 */
export class GameSceneEffectBus {
  private handler: ((request: GameSceneEffectRequest) => void) | null = null;

  /** Касты, которые эта вкладка уже сыграла сама: чат не должен их повторять. */
  private readonly played = new Set<string>();

  /** Подписка сцены; null — отписка. */
  register(handler: ((request: GameSceneEffectRequest) => void) | null): void {
    this.handler = handler;
  }

  /** Сообщает сцене о сработавшем правиле; без подписчика — ничего не делает. */
  play(request: GameSceneEffectRequest): void {
    if (request.cues.length === 0) {
      return;
    }

    if (this.handler === null) {
      // Тихий пропуск стоил нам одного круга отладки: сцена закрыта или ещё не
      // смонтирована — в дев-сборке об этом надо знать.
      if (import.meta.env.DEV) {
        console.warn('[scene-fx] сцена не подписана, эффект пропущен', request.targetKeys);
      }

      return;
    }

    this.handler(request);
  }

  /**
   * Запоминает каст, который вкладка сыграла сама.
   *
   * @param castKey Ключ каста.
   */
  markPlayed(castKey: string): void {
    if (castKey === '') {
      return;
    }
    this.played.add(castKey);
    // История не нужна: сверяемся только с кастами текущей вкладки.
    if (this.played.size > 64) {
      const oldest = this.played.values().next().value;
      if (oldest !== undefined) {
        this.played.delete(oldest);
      }
    }
  }

  /** Играла ли эта вкладка эффект каста сама. */
  wasPlayed(castKey: string): boolean {
    return castKey !== '' && this.played.has(castKey);
  }
}
