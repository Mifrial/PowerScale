import { computed, ref } from 'vue';
import type { Ref } from 'vue';

/** Зависимости настроек просмотра. */
interface SceneViewPreferencesOptions {
  preview: Ref<boolean>;
  selectedOnRoof: Ref<boolean>;
}

const SCENE_ANIMATION_KEY = 'scene.animation';
const WATER_ANIMATION_KEY = 'scene.waterAnimation';
const ROOFS_HIDDEN_KEY = 'scene.roofsHidden';

/**
 * Настройки просмотра сцены, сохраняемые в localStorage.
 *
 * Крыши зависят ещё и от предпросмотра: когда выбранный актор стоит на
 * проходимой крыше, она скрыта независимо от настройки.
 */
export function useSceneViewPreferences(options: SceneViewPreferencesOptions) {
  const sceneAnimation = ref(readSceneAnimation());
  const waterAnimation = ref(readWaterAnimation());
  const roofsHidden = ref(readRoofsHidden());
  const effectiveRoofsHidden = computed(
    () => roofsHidden.value && !(options.preview.value && options.selectedOnRoof.value),
  );

  function setSceneAnimation(value: boolean | null): void {
    sceneAnimation.value = value === true;
    window.localStorage.setItem(SCENE_ANIMATION_KEY, sceneAnimation.value ? '1' : '0');
  }

  function setWaterAnimation(value: boolean | null): void {
    waterAnimation.value = value === true;
    window.localStorage.setItem(WATER_ANIMATION_KEY, waterAnimation.value ? '1' : '0');
  }

  function setRoofsShown(value: boolean | null): void {
    roofsHidden.value = value !== true;
    window.localStorage.setItem(ROOFS_HIDDEN_KEY, roofsHidden.value ? '1' : '0');
  }

  /** Кнопка-иконка: показать или скрыть крыши. */
  function toggleRoofs(): void {
    setRoofsShown(roofsHidden.value);
  }

  return {
    sceneAnimation,
    waterAnimation,
    roofsHidden,
    effectiveRoofsHidden,
    setSceneAnimation,
    setWaterAnimation,
    setRoofsShown,
    toggleRoofs,
  };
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

  return !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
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

  return !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Крыши — настройка обзора: по умолчанию скрыты, чтобы добраться до комнат и
 * пола.
 */
function readRoofsHidden(): boolean {
  if (typeof window === 'undefined') {
    return true;
  }

  return window.localStorage.getItem(ROOFS_HIDDEN_KEY) !== '0';
}
