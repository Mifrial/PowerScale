import { defineStore } from 'pinia';
import { ref } from 'vue';

/** Имя открытой локации: страницы кладут после загрузки, резолвер крошек читает реактивно. */
export const useSceneStore = defineStore('scenes', () => {
  const currentSceneName = ref<string | null>(null);

  function setCurrentSceneName(name: string): void {
    currentSceneName.value = name;
  }

  return { currentSceneName, setCurrentSceneName };
});
