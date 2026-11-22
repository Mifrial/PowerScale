import { describe, expect, it } from 'vitest';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { SceneRugPattern } from '@/modules/Roleplay/Scene/Enum/SceneRugPattern';
import { SCENE_FURNITURE_OPTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FURNITURE';
import { SCENE_FIRE_LABEL, SceneFurnitureService } from '@/modules/Roleplay/Scene/Service/SceneFurnitureService';
import { SceneFireFlame } from '@/modules/Roleplay/Scene/Service/SceneFireAnimation';

const furniture = (kind: string, rotation = 0, extra: SceneElementProps = {}): SceneElement => ({
  id: 1,
  boardId: 1,
  kind: 'obstacle',
  shape: { type: 'rect', x: 100, y: 100, w: 96, h: 64 },
  props: { kind, height: 51, material: 'wood', rotation, ...extra },
  sortOrder: 0,
  targetBoardId: null,
  asset: null,
});

const rug = (pattern: SceneRugPattern, color?: string, accentColor?: string): SceneElement =>
  furniture('rug', 0, { color, accentColor, pattern });

describe('SceneFurnitureService', () => {
  const service = new SceneFurnitureService();

  it('рисует каждый предмет набора', () => {
    for (const option of SCENE_FURNITURE_OPTIONS) {
      const graphics = service.paint(furniture(option.value));

      expect(graphics, option.value).not.toBeNull();
      expect(graphics?.context.instructions.length, option.value).toBeGreaterThan(0);
    }
  });

  it('камин держит пламя в отдельных графиках', () => {
    const graphics = service.paint(furniture('fireplace'));

    const flames = graphics?.children.filter((child) => child.label === SCENE_FIRE_LABEL) ?? [];
    expect(flames.length, 'три языка пламени').toBe(3);
    for (const flame of flames) {
      expect(flame).toBeInstanceOf(SceneFireFlame);
    }
  });

  it('поворачивает предмет вокруг центра', () => {
    const graphics = service.paint(furniture('table', 90));

    expect(graphics?.rotation).toBeCloseTo(Math.PI / 2);
    expect(graphics?.pivot.x).toBe(148);
    expect(graphics?.pivot.y).toBe(132);
  });

  it('не рисует обычное препятствие и неизвестный подтип', () => {
    expect(service.paint(furniture(''))).toBeNull();
    expect(service.paint(furniture('throne'))).toBeNull();
  });

  function fillColors(element: SceneElement): number[] {
    const graphics = service.paint(element);

    return (graphics?.context.instructions ?? [])
      .filter((instruction) => instruction.action === 'fill')
      .map((instruction) => (instruction.data as { style: { color: number } }).style.color);
  }

  it('красит одеяло кровати выбранным цветом', () => {
    const defaultColors = fillColors(furniture('bed'));
    const colored = fillColors(furniture('bed', 0, { color: '#123456' }));

    expect(colored).toContain(0x123456);
    expect(colored).not.toEqual(defaultColors);
  });

  it('красит полотно и узор ковра разными цветами', () => {
    const colors = fillColors(rug('diamond', '#112233', '#445566'));

    expect(colors).toContain(0x112233);
    expect(colors).toContain(0x445566);
  });

  it('рисует разные узоры ковра по-разному', () => {
    const solid = fillColors(rug('solid'));
    const diamond = fillColors(rug('diamond'));
    const checker = fillColors(rug('checker'));

    expect(diamond.length).toBeGreaterThan(solid.length);
    expect(checker.length).toBeGreaterThan(solid.length);
    expect(checker.length).not.toBe(diamond.length);
  });

  it('неверный HEX цвет не ломает рисунок', () => {
    expect(fillColors(furniture('bed', 0, { color: 'red' }))).toEqual(fillColors(furniture('bed')));
  });

  it('письменный стол читается как рабочее место, а не как простой стол', () => {
    const desk = fillColors(furniture('desk'));
    const table = fillColors(furniture('table'));

    expect(desk).toContain(0xf2eadc); // лист пергамента и перо
    expect(desk).toContain(0x3a332c); // чернильница
    expect(desk.length).toBeGreaterThan(table.length);
  });

  it('кресло по умолчанию обито кожей', () => {
    expect(fillColors(furniture('armchair'))).toContain(0x6b4423);
  });
});
