import { beforeEach, describe, expect, it } from 'vitest';
import { useSceneRenderPreferences } from '@/modules/Roleplay/Scene/Composables/useSceneRenderPreferences';

describe('useSceneRenderPreferences', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  it('читает сохранённые анимации и разрешение', () => {
    localStorage.setItem('scene.animation', '0');
    localStorage.setItem('scene.waterAnimation', '0');
    localStorage.setItem('scene.renderScale', '0.75');

    const preferences = useSceneRenderPreferences();

    expect(preferences.sceneAnimation.value).toBe(false);
    expect(preferences.waterAnimation.value).toBe(false);
    expect(preferences.renderScale.value).toBe(0.75);
  });

  it('пишет настройки в те же ключи, что и редактор', () => {
    const preferences = useSceneRenderPreferences();

    preferences.setSceneAnimation(false);
    preferences.setWaterAnimation(false);
    preferences.setRenderScale(0.5);

    expect(localStorage.getItem('scene.animation')).toBe('0');
    expect(localStorage.getItem('scene.waterAnimation')).toBe('0');
    expect(localStorage.getItem('scene.renderScale')).toBe('0.5');
  });

  it('сбрасывает анимацию в false на любом не-true значении', () => {
    const preferences = useSceneRenderPreferences();

    preferences.setSceneAnimation(null);
    preferences.setWaterAnimation(undefined as unknown as boolean);

    expect(preferences.sceneAnimation.value).toBe(false);
    expect(preferences.waterAnimation.value).toBe(false);
  });

  it('неизвестное разрешение читается как полное', () => {
    localStorage.setItem('scene.renderScale', '0.42');
    expect(useSceneRenderPreferences().renderScale.value).toBe(1);

    localStorage.removeItem('scene.renderScale');
    expect(useSceneRenderPreferences().renderScale.value).toBe(1);

    localStorage.setItem('scene.renderScale', 'мусор');
    expect(useSceneRenderPreferences().renderScale.value).toBe(1);
  });
});
