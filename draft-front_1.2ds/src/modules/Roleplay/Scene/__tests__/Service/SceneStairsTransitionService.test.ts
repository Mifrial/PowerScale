import { describe, expect, it } from 'vitest';
import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import { SceneDraftMapper } from '@/modules/Roleplay/Scene/Service/SceneDraftMapper';
import { SceneStairsTransitionService } from '@/modules/Roleplay/Scene/Service/SceneStairsTransitionService';

const mapper = new SceneDraftMapper();
const service = new SceneStairsTransitionService();

function draftWithStairs(targetBoardId: number | null) {
  const detail: SceneDetail = {
    id: 1,
    ownerId: 1,
    name: 'Локация',
    description: '',
    resolution: 64,
    schemaVersion: 1,
    lighting: 'day',
    weather: 'none',
    isArchived: false,
    version: 1,
    updatedBy: null,
    createdAt: 0,
    updatedAt: 0,
    canEdit: true,
    boards: [
      {
        id: 3,
        name: 'Поле',
        sortOrder: 0,
        baseFile: null,
        boundWidth: 5120,
        boundHeight: 5120,
        occupancyCell: 16,
        zQuantum: 16,
        gridStep: 32,
      },
      {
        id: 4,
        name: '2 этаж',
        sortOrder: 1,
        baseFile: null,
        boundWidth: 1408,
        boundHeight: 1216,
        occupancyCell: 16,
        zQuantum: 16,
        gridStep: 32,
      },
    ],
    elements: [
      {
        id: 94,
        boardId: 3,
        kind: 'support',
        shape: { type: 'rect', x: 3039, y: 1878, w: 88, h: 522 },
        props: { kind: 'stairs', elevation: 128, height: 16, rotation: 180, speed: 100 },
        sortOrder: 9,
        targetBoardId,
        asset: null,
      },
    ],
    enclosures: [
      {
        id: 1,
        parentBoardId: 3,
        childBoardId: 4,
        footprint: { type: 'rect', x: 1983, y: 1614, w: 1408, h: 1216 },
        elevation: 128,
        label: null,
        sortOrder: 0,
      },
    ],
  };

  return mapper.fromDetail(detail);
}

function generated(elements: SceneDraftElement[], role: string): SceneDraftElement {
  const element = elements.find((item) => item.props.stairsTransitionRole === role);
  if (element === undefined) {
    throw new Error(`нет элемента ${role}`);
  }

  return element;
}

describe('SceneStairsTransitionService', () => {
  it('создаёт площадки на обоих полях и колодец из геометрии марша', () => {
    const draft = draftWithStairs(4);
    const nextId = { value: -1 };

    service.sync(draft, () => nextId.value--);

    expect(draft.elements).toHaveLength(4);
    const lower = generated(draft.elements, 'lower');
    const upper = generated(draft.elements, 'upper');
    const well = generated(draft.elements, 'well');
    expect(lower.boardId).toBe(3);
    expect(lower.shape).toEqual({ type: 'rect', x: 3047, y: 1878, w: 72, h: 128 });
    expect(lower.targetBoardId).toBe(4);
    expect(upper.boardId).toBe(4);
    // Верхняя площадка стоит на полу выше торца марша, а не над ступенями.
    expect(upper.shape).toEqual({ type: 'rect', x: 1064, y: 136, w: 72, h: 128 });
    expect(upper.targetBoardId).toBe(3);
    expect(well.boardId).toBe(4);
    // Колодец начинается у самого верха марша: над маршем нет проходимой плиты.
    expect(well.shape).toEqual({ type: 'rect', x: 1056, y: 264, w: 88, h: 522 });
    expect(well.targetBoardId).toBeNull();
    expect(well.props.state).toBe('closed');
  });

  it('пересчитывает спутники при изменении марша, сохраняя их id', () => {
    const draft = draftWithStairs(4);
    const nextId = { value: -1 };
    service.sync(draft, () => nextId.value--);
    const before = draft.elements.filter((item) => item.props.generatedByStairs === 94).map((item) => item.id);

    const stairs = draft.elements.find((item) => item.id === 94);
    if (stairs === undefined || stairs.shape.type !== 'rect') {
      throw new Error('нет марша');
    }
    stairs.shape = { ...stairs.shape, w: 96, x: 3035 };
    service.sync(draft, () => nextId.value--);

    const after = draft.elements.filter((item) => item.props.generatedByStairs === 94).map((item) => item.id);
    expect(after).toEqual(before);
    expect(generated(draft.elements, 'lower').shape).toEqual({ type: 'rect', x: 3043, y: 1878, w: 80, h: 128 });
  });

  it('убирает спутников, когда у лестницы нет целевого поля', () => {
    const draft = draftWithStairs(4);
    const nextId = { value: -1 };
    service.sync(draft, () => nextId.value--);

    const stairs = draft.elements.find((item) => item.id === 94);
    if (stairs === undefined) {
      throw new Error('нет марша');
    }
    stairs.targetBoardId = null;
    service.sync(draft, () => nextId.value--);

    expect(draft.elements).toHaveLength(1);
  });
});
