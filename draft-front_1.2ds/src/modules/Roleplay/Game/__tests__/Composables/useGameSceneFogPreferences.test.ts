import { beforeEach, describe, expect, it } from 'vitest';
import { useGameSceneFogPreferences } from '@/modules/Roleplay/Game/Composables/useGameSceneFogPreferences';

describe('useGameSceneFogPreferences', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  it('по умолчанию ведущий видит всё', () => {
    expect(useGameSceneFogPreferences().masterSeeAll.value).toBe(true);
  });

  it('запоминает выключенный «Видеть всё» в браузере', () => {
    const preferences = useGameSceneFogPreferences();
    preferences.setMasterSeeAll(false);

    expect(preferences.masterSeeAll.value).toBe(false);
    expect(localStorage.getItem('gameScene.fogMasterSeeAll')).toBe('0');
    expect(useGameSceneFogPreferences().masterSeeAll.value).toBe(false);

    preferences.setMasterSeeAll(true);
    expect(useGameSceneFogPreferences().masterSeeAll.value).toBe(true);
  });
});
