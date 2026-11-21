import { describe, expect, it } from 'vitest';
import { SCENE_DRAW_ZOOM } from '@/modules/Roleplay/Scene/Service/SceneZoom';

describe('SCENE_DRAW_ZOOM', () => {
  it('линии пекутся под фиксированный масштаб, а не под текущий зум', () => {
    // Зум меняет только масштаб контейнера: пересборка сцены стоит 150–350 мс,
    // а зависит от зума лишь горсточка обводок. Постоянная экранная толщина
    // линий эти деньги не стоит, поэтому слои больше не пересобираются.
    expect(SCENE_DRAW_ZOOM).toBe(1);
  });
});
