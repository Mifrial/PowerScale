import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import { SceneWorldGeometryService } from '@/modules/Roleplay/Scene/Service/SceneWorldGeometryService';

const service = new SceneWorldGeometryService();

function board(id: number): SceneBoard {
  return {
    id,
    name: `Поле ${id}`,
    sortOrder: id,
    baseFile: null,
    boundWidth: 640,
    boundHeight: 480,
    occupancyCell: 16,
    zQuantum: 16,
    gridStep: 0,
  };
}

function enclosure(parentBoardId: number, childBoardId: number): SceneEnclosure {
  return {
    id: childBoardId,
    parentBoardId,
    childBoardId,
    footprint: { type: 'rect', x: 0, y: 0, w: 320, h: 240 },
    elevation: 128,
    label: null,
    sortOrder: 0,
  };
}

function opening(id: number, boardId: number, targetBoardId: number, x: number, y: number): SceneElement {
  return {
    id,
    boardId,
    kind: 'opening',
    shape: { type: 'rect', x, y, w: 40, h: 40 },
    props: { kind: 'teleport' },
    sortOrder: id,
    targetBoardId,
    asset: null,
  };
}

describe('SceneWorldGeometryService', () => {
  it('корень — верхнее поле цепочки вложений, а не активное', () => {
    const boards = [board(1), board(2)];
    const enclosures = [enclosure(1, 2)];

    expect(service.rootOf(boards, enclosures, 2)).toBe(1);
    expect(service.rootOf(boards, enclosures, 1)).toBe(1);
    expect(service.rootOf(boards, enclosures, 99)).toBeNull();
  });

  it('переводит точку в мир корня с масштабом и абсолютной отметкой', () => {
    const boards = [board(1), board(2)];
    const enclosures = [enclosure(1, 2)];

    expect(service.worldPoint(boards, enclosures, 2, [100, 100], 32)).toEqual({
      x: 50,
      y: 50,
      z: 160,
      rootBoardId: 1,
    });
    expect(service.worldPoint(boards, enclosures, 2, [100, 100])).toEqual({
      x: 50,
      y: 50,
      z: 128,
      rootBoardId: 1,
    });
    expect(service.worldPoint(boards, enclosures, 99, [0, 0])).toBeNull();
  });

  it('парные проёмы разных корней отдаёт центрами в своих мирах', () => {
    const boards = [board(1), board(2)];
    const elements = [opening(10, 1, 2, 100, 80), opening(11, 2, 1, 200, 180)];

    expect(service.portalLinks(boards, [], elements)).toEqual([
      {
        fromBoardId: 1,
        toBoardId: 2,
        kind: 'teleport',
        from: { x: 120, y: 100, z: 0, rootBoardId: 1 },
        to: { x: 220, y: 200, z: 0, rootBoardId: 2 },
        fromPoint: [120, 100],
        toPoint: [220, 200],
      },
    ]);
  });

  it('пара внутри общего корня — не перехода между корнями', () => {
    const boards = [board(1), board(2)];
    const elements = [opening(10, 1, 2, 100, 80), opening(11, 2, 1, 200, 180)];

    expect(service.portalLinks(boards, [enclosure(1, 2)], elements)).toEqual([]);
  });

  it('проём без обратной ссылки не считается парой', () => {
    const boards = [board(1), board(2)];
    const elements = [opening(10, 1, 2, 100, 80)];

    expect(service.portalLinks(boards, [], elements)).toEqual([]);
  });
});
