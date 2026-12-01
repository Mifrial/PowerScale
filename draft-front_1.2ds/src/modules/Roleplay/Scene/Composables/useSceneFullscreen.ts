import { useFullscreen, type FullscreenHandle } from '@/modules/Core/UI/Composables/useFullscreen';

/** Что разворачивается и как вписать карту в новый размер. */
export interface SceneFullscreenOptions {
  /** Элемент страницы для нативного fullscreen; null — только CSS-оверлей. */
  target: () => HTMLElement | null;
  /** Вписать карту в текущий размер контейнера. */
  fit: () => void;
}

/** Разворот просмотра на весь экран: нативный API плюс запасной оверлей. */
export type SceneFullscreen = FullscreenHandle;

/**
 * Полноэкранный просмотр карты.
 *
 * Состояние `full` сразу включает CSS-оверлей на весь viewport, а после входа,
 * выхода и перестройки панелей карта вписывается в новый размер.
 */
export function useSceneFullscreen(options: SceneFullscreenOptions): SceneFullscreen {
  /** Вписывает карту: сразу и ещё дважды, пока идёт переход раскладки. */
  function refit(): void {
    const fit = (): void => options.fit();
    window.requestAnimationFrame(fit);
    window.setTimeout(fit, 120);
    window.setTimeout(fit, 400);
  }

  return useFullscreen(options.target, refit);
}
