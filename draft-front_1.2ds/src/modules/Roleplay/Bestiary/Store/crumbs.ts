import { defineStore } from 'pinia';
import { ref } from 'vue';

/**
 * Названия паков для хлебных крошек.
 *
 * Маршрут знает только id (`/bestiary/7`), а крошка должна показывать имя.
 * Страницы после загрузки кладут сюда название, крошки читают его реактивно.
 */
export const useBestiaryCrumbStore = defineStore('bestiaryCrumbs', () => {
  const packs = ref<Record<string, string>>({});

  function setPack(id: string | number, title: string): void {
    const key = String(id);
    if (key === '' || title.trim() === '') return;
    packs.value = { ...packs.value, [key]: title };
  }

  function getPackTitle(id: string | number): string | null {
    return packs.value[String(id)] ?? null;
  }

  function forgetPack(id: string | number): void {
    const next = { ...packs.value };
    delete next[String(id)];
    packs.value = next;
  }

  return { packs, setPack, getPackTitle, forgetPack };
});
