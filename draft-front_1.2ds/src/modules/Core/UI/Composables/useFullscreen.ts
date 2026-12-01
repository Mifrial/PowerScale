import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

/** Разворот элемента на весь экран и состояние режима для CSS-запасного варианта. */
export interface FullscreenHandle {
  full: Ref<boolean>;
  toggle(): Promise<void>;
  open(): Promise<void>;
  close(): Promise<void>;
}

/** Настройки режима: `native: false` оставляет только CSS-оверлей на весь viewport. */
export interface FullscreenOptions {
  /** Запрашивать нативный fullscreen браузера; по умолчанию да. */
  native?: boolean;
}

/**
 * Полноэкранный режим элемента.
 *
 * Состояние включается сразу, не дожидаясь промиса: часть встроенных браузеров
 * не даёт нативный fullscreen, и тогда остаётся CSS-оверлей на весь viewport.
 * `onChange` вызывается после входа и выхода, в том числе когда режим снял сам
 * браузер по Esc.
 *
 * @param target Элемент для нативного fullscreen.
 * @param onChange Перестройка вида после смены размера.
 * @param options Нативный запрос можно выключить: CSS-оверлей не прячет
 *   меню и диалоги, которые живут в `body`.
 */
export function useFullscreen(
  target: () => HTMLElement | null,
  onChange?: () => void,
  options: FullscreenOptions = {},
): FullscreenHandle {
  const native = options.native !== false;
  const full = ref(false);

  async function open(): Promise<void> {
    full.value = true;
    onChange?.();
    if (!native) return;
    try {
      // Не ждём промис: оверлей на весь viewport уже работает.
      void target()
        ?.requestFullscreen?.()
        .catch(() => undefined);
    } catch {
      // Браузер запретил нативный fullscreen — остаётся CSS-оверлей.
    }
  }

  async function close(): Promise<void> {
    full.value = false;
    if (native && document.fullscreenElement) {
      try {
        await document.exitFullscreen();
      } catch {
        // Уже вышли или браузер не дал — оверлей всё равно снимаем.
      }
    }
    onChange?.();
  }

  async function toggle(): Promise<void> {
    if (full.value) {
      await close();

      return;
    }

    await open();
  }

  function onFullscreenChange(): void {
    if (!document.fullscreenElement) {
      full.value = false;
    }
    onChange?.();
  }

  onMounted(() => {
    if (!native) return;
    document.addEventListener('fullscreenchange', onFullscreenChange);
  });
  onBeforeUnmount(() => document.removeEventListener('fullscreenchange', onFullscreenChange));

  return { full, toggle, open, close };
}
