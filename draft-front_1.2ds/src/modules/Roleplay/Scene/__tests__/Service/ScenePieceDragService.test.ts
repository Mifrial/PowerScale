import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import { ScenePieceDragService } from '@/modules/Roleplay/Scene/Service/ScenePieceDragService';

const service = new ScenePieceDragService();

function board(id: number, width: number, height: number): SceneBoard {
  return {
    id,
    name: `Поле ${id}`,
    sortOrder: id,
    baseFile: null,
    boundWidth: width,
    boundHeight: height,
    occupancyCell: 16,
    zQuantum: 16,
    gridStep: 0,
  };
}

function scene(): SceneRenderModel {
  const enclosure: SceneEnclosure = {
    id: 4,
    parentBoardId: 3,
    childBoardId: 4,
    footprint: { type: 'rect', x: 1983, y: 1614, w: 1408, h: 1216 },
    elevation: 128,
    label: null,
    sortOrder: 0,
  };
  const landing: SceneElement = {
    id: 92,
    boardId: 4,
    kind: 'opening',
    shape: { type: 'rect', x: 1048, y: 286, w: 96, h: 190 },
    props: { kind: 'stairs', state: 'open' },
    sortOrder: 92,
    targetBoardId: 3,
    asset: null,
  };
  const well: SceneElement = {
    ...landing,
    id: 93,
    shape: { type: 'rect', x: 1056, y: 476, w: 88, h: 310 },
    props: { kind: 'stairs', state: 'closed' },
    targetBoardId: null,
  };

  return {
    activeBoardId: 4,
    resolution: 64,
    boards: [board(3, 5120, 5120), board(4, 1408, 1216)],
    elements: [landing, well],
    enclosures: [enclosure],
    selection: [],
    mode: 'play',
  };
}

describe('ScenePieceDragService', () => {
  it('переводит фигуру на нижний этаж через колодец', () => {
    expect(service.resolveTarget(scene(), [3083, 2200], 4, [0, 0])).toEqual({
      point: [3083, 2200],
      boardId: 3,
    });
  });

  it('оставляет фигуру на верхнем этаже на площадке перехода', () => {
    expect(service.resolveTarget(scene(), [3079, 1995], 4, [5, 7])).toEqual({
      point: [1091, 374],
      boardId: 4,
    });
  });

  it('не отдаёт перетаскивание нижней фигуры верхнему этажу', () => {
    expect(service.resolveTarget(scene(), [3083, 2200], 3, [0, 0])).toEqual({
      point: [3083, 2200],
      boardId: 3,
    });
  });
});
