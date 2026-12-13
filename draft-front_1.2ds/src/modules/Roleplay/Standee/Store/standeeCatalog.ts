import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import { getStandeeApi } from '@/modules/Roleplay/Standee/init';

/** Сводная ревизия каталога: меняется при правке любого набора. */
function revisionOf(packs: readonly StandeePack[]): string {
  return packs
    .map((pack) => `${pack.code}@${pack.revision}`)
    .sort()
    .join('|');
}

/**
 * Каталог активных наборов моделек.
 *
 * Один запрос на сессию (`ensureLoaded`); повторный `load` нужен после правки
 * набора, чтобы новый `publicId` кадра подхватился без перезагрузки страницы.
 */
export const useStandeeCatalogStore = defineStore('standeeCatalog', () => {
  const packs = ref<StandeePack[]>([]);
  const isLoading = ref(false);
  const isLoaded = ref(false);
  const error = ref<string | null>(null);
  let inFlight: Promise<void> | null = null;
  let requestSequence = 0;

  const byCode = computed(() => new Map(packs.value.map((pack) => [pack.code, pack])));
  const listed = computed(() => packs.value.filter((pack) => pack.isListed));
  const revision = computed(() => revisionOf(packs.value));

  /** Перезапрашивает каталог; неизменившуюся ревизию не применяет. */
  async function load(signal?: AbortSignal): Promise<void> {
    const sequence = ++requestSequence;
    isLoading.value = true;
    error.value = null;
    try {
      const next = await getStandeeApi().list(signal);
      if (sequence !== requestSequence) return;
      if (isLoaded.value && revisionOf(next) === revision.value) return;
      packs.value = next;
      isLoaded.value = true;
    } catch (caught) {
      if (sequence !== requestSequence) return;
      if (caught instanceof DOMException && caught.name === 'AbortError') return;
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить наборы моделек';
    } finally {
      if (sequence === requestSequence) isLoading.value = false;
    }
  }

  /** Загружает каталог один раз; одновременные вызовы ждут один запрос. */
  function ensureLoaded(): Promise<void> {
    if (isLoaded.value || error.value !== null) {
      return Promise.resolve();
    }
    if (inFlight !== null) {
      return inFlight;
    }
    const job = load().finally(() => {
      inFlight = null;
    });
    inFlight = job;

    return job;
  }

  /** Сбрасывает каталог: повторная сборка приложения и тесты. */
  function reset(): void {
    requestSequence += 1;
    packs.value = [];
    isLoaded.value = false;
    isLoading.value = false;
    error.value = null;
    inFlight = null;
  }

  return { packs, isLoading, isLoaded, error, byCode, listed, revision, load, ensureLoaded, reset };
});
