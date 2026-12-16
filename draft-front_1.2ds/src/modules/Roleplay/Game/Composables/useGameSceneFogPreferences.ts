import { ref } from 'vue';

const MASTER_SEE_ALL_KEY = 'gameScene.fogMasterSeeAll';

/**
 * Личные настройки ведущего для тумана войны.
 *
 * «Видеть всё» по умолчанию включено: ведущий видит всю сцену, пока сам не
 * решит смотреть её глазами своих НПС. Ключ хранится в браузере, как и
 * остальные личные настройки просмотра.
 */
export function useGameSceneFogPreferences() {
  const masterSeeAll = ref(readMasterSeeAll());

  function setMasterSeeAll(value: boolean | null): void {
    masterSeeAll.value = value === true;
    if (typeof window !== 'undefined') {
      window.localStorage.setItem(MASTER_SEE_ALL_KEY, masterSeeAll.value ? '1' : '0');
    }
  }

  return { masterSeeAll, setMasterSeeAll };
}

function readMasterSeeAll(): boolean {
  if (typeof window === 'undefined') {
    return true;
  }

  return window.localStorage.getItem(MASTER_SEE_ALL_KEY) !== '0';
}
