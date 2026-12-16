import type { ActionError } from '@/modules/Core/Engine/Dto/ActionError';

/** Колбэки SSE: успешное открытие, кадр события, отказ канала и штатное закрытие потока. */
export interface SseHandlers {
  /** Сервер ответил 2xx и поток открыт (до первого кадра). */
  onOpen?: () => void;
  onEvent: (eventName: string, payload: unknown) => void;
  onError: (error: ActionError) => void;
  /** Сервер закрыл поток сам (потолок жизни), а не ошибка канала. */
  onEnd?: () => void;
}
