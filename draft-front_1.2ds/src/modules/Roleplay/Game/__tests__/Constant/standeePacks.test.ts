import { describe, expect, it } from 'vitest';
import { CHARACTER_APPEARANCE_PACKS } from '@/modules/Roleplay/Character/Constant/Character/CHARACTER_APPEARANCE_PACKS';
import { SCENE_STANDEE_PACKS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_PACKS';
import { SCENE_STANDEE_GEOMETRY } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STANDEE_GEOMETRY';

/**
 * Коды наборов объявлены дважды: в выборе персонажа (Character) и в каталоге
 * кадров (Scene). Модули друг о друге не знают, поэтому совпадение держит тест
 * того модуля, который видит оба, — Game.
 */
describe('каталоги наборов стендалки', () => {
  it('каждый набор выбора есть в каталоге кадров сцены', () => {
    for (const pack of CHARACTER_APPEARANCE_PACKS) {
      expect(SCENE_STANDEE_PACKS[pack.code], `нет кадров для набора ${pack.code}`).toBeDefined();
    }
  });

  it('в каталоге кадров все пять базовых видов', () => {
    for (const pack of Object.values(SCENE_STANDEE_PACKS)) {
      expect(Object.keys(pack.views).sort()).toEqual(['back', 'back34', 'front', 'front34', 'side']);
    }
  });

  it('геометрия кадра кратна экранному масштабу', () => {
    expect(SCENE_STANDEE_GEOMETRY.designHeight).toBe(180);
    expect(SCENE_STANDEE_GEOMETRY.canvasHeight).toBeGreaterThan(SCENE_STANDEE_GEOMETRY.designHeight);
    expect(SCENE_STANDEE_GEOMETRY.anchorY).toBeLessThan(SCENE_STANDEE_GEOMETRY.canvasHeight);
  });
});
