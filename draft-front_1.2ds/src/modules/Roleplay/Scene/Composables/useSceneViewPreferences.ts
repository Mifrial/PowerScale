import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import { useSceneRenderPreferences } from '@/modules/Roleplay/Scene/Composables/useSceneRenderPreferences';

/** Зависимости настроек просмотра. */
interface SceneViewPreferencesOptions {
  preview: Ref<boolean>;
  selectedOnRoof: Ref<boolean>;
}

const ROOFS_HIDDEN_KEY = 'scene.roofsHidden';

/**
 * Настройки просмотра сцены, сохраняемые в localStorage.
 *
 * Анимации общие с игровой оболочкой и лежат в `useSceneRenderPreferences`.
 * Крыши зависят ещё и от предпросмотра: когда выбранный актор стоит на
 * проходимой крыше, она скрыта независимо от настройки.
 */
export function useSceneViewPreferences(options: SceneViewPreferencesOptions) {
  const render = useSceneRenderPreferences();
  const roofsHidden = ref(readRoofsHidden());
  const effectiveRoofsHidden = computed(
    () => roofsHidden.value && !(options.preview.value && options.selectedOnRoof.value),
  );

  function setRoofsShown(value: boolean | null): void {
    roofsHidden.value = value !== true;
    window.localStorage.setItem(ROOFS_HIDDEN_KEY, roofsHidden.value ? '1' : '0');
  }

  /** Кнопка-иконка: показать или скрыть крыши. */
  function toggleRoofs(): void {
    setRoofsShown(roofsHidden.value);
  }

  return {
    sceneAnimation: render.sceneAnimation,
    waterAnimation: render.waterAnimation,
    renderScale: render.renderScale,
    roofsHidden,
    effectiveRoofsHidden,
    setSceneAnimation: render.setSceneAnimation,
    setWaterAnimation: render.setWaterAnimation,
    setRenderScale: render.setRenderScale,
    setRoofsShown,
    toggleRoofs,
  };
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
