import { describe, expect, it } from 'vitest';
import type { Router } from 'vue-router';
import {
  GAME_DEPLOY_ZONE_COLOR,
  GAME_SCENE_SETUP_TOOLS,
  GAME_SCENE_TOOLS,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_TOOLS';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';

describe('GAME_SCENE_TOOLS', () => {
  it('даёт прямоугольную и полигональную зону расстановки', () => {
    const zones = GAME_SCENE_TOOLS.filter((tool) => tool.kind === 'deploy_zone');

    expect(zones.map((tool) => tool.shapeType)).toEqual(['rect', 'polygon']);
    expect(zones.every((tool) => tool.props.color === GAME_DEPLOY_ZONE_COLOR)).toBe(true);
  });

  it('не подменяет постановку фигур геометрическим инструментом', () => {
    expect(GAME_SCENE_TOOLS.every((tool) => tool.kind === 'deploy_zone')).toBe(true);
  });

  it('подключает зоны к общему редактору сцены', () => {
    const document = new GameSceneEditorDocument(20, {} as Router);

    expect(document.tools.map((tool) => tool.id)).toEqual(
      expect.arrayContaining(['deploy-zone', 'deploy-zone-polygon', 'wall']),
    );
  });

  it('в режиме расстановки оставляет только выбор', () => {
    expect(GAME_SCENE_SETUP_TOOLS.map((tool) => tool.id)).toEqual(['select']);
  });
});
