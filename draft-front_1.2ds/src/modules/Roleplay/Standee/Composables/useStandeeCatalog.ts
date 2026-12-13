import { useStandeeCatalogStore } from '@/modules/Roleplay/Standee/Store/standeeCatalog';

/**
 * Фасад каталога наборов для других модулей.
 *
 * Чужой модуль не импортирует стор напрямую: только эту функцию из `init.ts`.
 */
export function useStandeeCatalog() {
  return useStandeeCatalogStore();
}
