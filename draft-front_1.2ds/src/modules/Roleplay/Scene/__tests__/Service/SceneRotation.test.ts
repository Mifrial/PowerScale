import { describe, expect, it } from 'vitest';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { sceneCanRotate, sceneRotateGrip } from '@/modules/Roleplay/Scene/Service/SceneRotation';

const rect: SceneShape = { type: 'rect', x: 0, y: 0, w: 60, h: 60 };

const element = (kind: SceneElement['kind'], props: SceneElement['props'], shape: SceneShape = rect): SceneElement => ({
  id: 1,
  boardId: 1,
  kind,
  shape,
  props,
  sortOrder: 0,
  targetBoardId: null,
  asset: null,
});

describe('sceneCanRotate', () => {
  it('показывает ручку у мебели и опор', () => {
    expect(sceneCanRotate(element('obstacle', { kind: 'sofa' }))).toBe(true);
    expect(sceneCanRotate(element('support', { kind: 'stairs' }))).toBe(true);
  });

  it('не показывает ручку у обычного препятствия и непрямоугольной фигуры', () => {
    expect(sceneCanRotate(element('obstacle', {}))).toBe(false);
    expect(sceneCanRotate(element('obstacle', { kind: 'sofa' }, { type: 'polygon', points: [] }))).toBe(false);
  });
});

describe('sceneRotateGrip', () => {
  const shape = { x: 100, y: 100, w: 60, h: 40 };

  it('держит отступ в 24 экранных пикселя при любом масштабе поля', () => {
    for (const zoom of [0.25, 0.5, 1, 1.5]) {
      const grip = sceneRotateGrip(shape, 0, zoom);
      expect((100 - grip[1]) * zoom).toBeCloseTo(24);
    }
  });

  it('поворачивает ручку вместе с объектом', () => {
    const grip = sceneRotateGrip(shape, 90, 1);
    expect(grip[0]).toBeCloseTo(174);
    expect(grip[1]).toBeCloseTo(120);
  });
});
