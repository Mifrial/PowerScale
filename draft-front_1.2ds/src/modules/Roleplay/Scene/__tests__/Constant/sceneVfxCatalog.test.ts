import { describe, expect, it } from 'vitest';
import { SCENE_VFX_EFFECTS } from '@/modules/Roleplay/Rule/Constant/Ability/SCENE_VFX_EFFECTS';
import { SCENE_FX_SHEETS, SCENE_FX_WAVES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Справочник правил и реестр листов сцены не должны разъезжаться.
 *
 * Редактор предлагает id из справочника правила, а сцена умеет играть только
 * те id, для которых есть запечённый лист. Неизвестный id сцена молча
 * пропускает — эта проверка ловит расхождение на гейте, а не в бою.
 */
describe('справочник эффектов сцены', () => {
  it('каждый эффект справочника умеет играть сцена', () => {
    const playable = new Set<string>([...Object.keys(SCENE_FX_SHEETS), ...SCENE_FX_WAVES]);
    const missing = SCENE_VFX_EFFECTS.map((effect) => effect.id).filter((id) => !playable.has(id));

    expect(missing).toEqual([]);
  });
});
