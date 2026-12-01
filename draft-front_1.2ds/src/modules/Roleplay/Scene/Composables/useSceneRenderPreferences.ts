import { ref } from 'vue';
import type { SceneRenderScale } from '@/modules/Roleplay/Scene/Enum/SceneRenderScale';

const SCENE_ANIMATION_KEY = 'scene.animation';
const WATER_ANIMATION_KEY = 'scene.waterAnimation';
const RENDER_SCALE_KEY = 'scene.renderScale';

/**
 * Личные настройки отрисовки сцены: анимации и разрешение карты.
 *
 * Ключи общие с редактором: выключенная анимация действует и в игре, и в
 * просмотре. Это настройки пользователя, а не свойство локации, поэтому они
 * переживают перезагрузку и не дублируются в сцене.
 */
export function useSceneRenderPreferences() {
  const sceneAnimation = ref(readSceneAnimation());
  const waterAnimation = ref(readWaterAnimation());
  const renderScale = ref<SceneRenderScale>(readRenderScale());

  function setSceneAnimation(value: boolean | null): void {
    sceneAnimation.value = value === true;
    window.localStorage.setItem(SCENE_ANIMATION_KEY, sceneAnimation.value ? '1' : '0');
  }

  function setWaterAnimation(value: boolean | null): void {
    waterAnimation.value = value === true;
    window.localStorage.setItem(WATER_ANIMATION_KEY, waterAnimation.value ? '1' : '0');
  }

  function setRenderScale(value: SceneRenderScale | null): void {
    renderScale.value = isRenderScale(value) ? value : 1;
    window.localStorage.setItem(RENDER_SCALE_KEY, String(renderScale.value));
  }

  return { sceneAnimation, waterAnimation, renderScale, setSceneAnimation, setWaterAnimation, setRenderScale };
}

function readSceneAnimation(): boolean {
  if (typeof window === 'undefined') {
    return true;
  }

  const stored = window.localStorage.getItem(SCENE_ANIMATION_KEY);
  if (stored === '0') {
    return false;
  }

  if (stored === '1') {
    return true;
  }

  return !prefersReducedMotion();
}

function readWaterAnimation(): boolean {
  if (typeof window === 'undefined') {
    return true;
  }

  const stored = window.localStorage.getItem(WATER_ANIMATION_KEY);
  if (stored === '0') {
    return false;
  }

  if (stored === '1') {
    return true;
  }

  return !prefersReducedMotion();
}

/** Неизвестное значение (старая запись, ручная правка) читается как полное разрешение. */
function readRenderScale(): SceneRenderScale {
  if (typeof window === 'undefined') {
    return 1;
  }

  const stored = Number(window.localStorage.getItem(RENDER_SCALE_KEY));

  return isRenderScale(stored) ? stored : 1;
}

/** Системная просьба не анимировать: в jsdom и старых браузерах её может не быть. */
function prefersReducedMotion(): boolean {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }

  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function isRenderScale(value: unknown): value is SceneRenderScale {
  return value === 1 || value === 0.75 || value === 0.5;
}
