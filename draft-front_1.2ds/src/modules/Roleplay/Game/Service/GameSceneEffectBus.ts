import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';

/** Сколько ключей помнить: история нужна только на время боя. */
const REMEMBERED_KEYS = 64;

/**
 * Очередь событий, которым нужна сцена.
 *
 * Боевые диалоги не держат рендерер: они лишь сообщают, что правило
 * сработало. Сцена, если открыта, подписывается на очередь и сама решает,
 * где стоят фигуры и что играть.
 */
export class GameSceneEffectBus {
  private handler: ((request: GameSceneEffectRequest) => void) | null = null;

  /** События, которые эта вкладка уже сыграла: ответ сервера и чат не дублируют друг друга. */
  private readonly played = new Set<string>();

  /** Касты, которые ведёт эта вкладка: их сообщения в чате не играем. */
  private readonly owned = new Set<string>();

  /** Подписка сцены; null — отписка. */
  register(handler: ((request: GameSceneEffectRequest) => void) | null): void {
    this.handler = handler;
  }

  /**
   * Сообщает сцене о сработавшем правиле; без подписчика — ничего не делает.
   *
   * Эффект с ключом играется один раз, кто бы его ни прислал первым — ответ
   * каста или сообщение чата.
   */
  play(request: GameSceneEffectRequest): void {
    if (request.cues.length === 0) {
      return;
    }

    const castKey = request.castKey;
    if (castKey !== undefined && castKey !== '') {
      if (this.played.has(castKey)) {
        return;
      }
      this.remember(this.played, castKey);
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
   * Запоминает каст, который ведёт эта вкладка.
   *
   * Прыжки цепи приходят с ключом `castId:hop:N`; вкладка, которая ведёт цепь,
   * играет их по ответам сервера, а не из чата.
   *
   * @param castKey Ключ каста или прыжка.
   */
  markOwned(castKey: string): void {
    const castId = this.castIdOf(castKey);
    if (castId === '') {
      return;
    }
    this.remember(this.owned, castId);
  }

  /** Играла ли эта вкладка эффект этого события. */
  wasPlayed(castKey: string): boolean {
    return castKey !== '' && this.played.has(castKey);
  }

  /** Ведёт ли эта вкладка каст (включая его прыжки цепи). */
  isOwned(castKey: string): boolean {
    return castKey !== '' && this.owned.has(this.castIdOf(castKey));
  }

  /** Ключ каста без номера прыжка. */
  private castIdOf(castKey: string): string {
    const hop = castKey.indexOf(':hop:');

    return hop === -1 ? castKey : castKey.slice(0, hop);
  }

  /** Добавляет ключ, не давая набору расти бесконечно. */
  private remember(keys: Set<string>, key: string): void {
    keys.add(key);
    if (keys.size > REMEMBERED_KEYS) {
      const oldest = keys.values().next().value;
      if (oldest !== undefined) {
        keys.delete(oldest);
      }
    }
  }
}
