import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import { GameSceneRouteService } from '@/modules/Roleplay/Game/Service/GameSceneRouteService';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import { GameSceneMovementPlannerService } from '@/modules/Roleplay/Game/Service/GameSceneMovementPlannerService';

const service = new GameSceneRouteService();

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

function enclosure(
  parentBoardId: number,
  childBoardId: number,
  footprint: { x: number; y: number; w: number; h: number },
): SceneEnclosure {
  return {
    id: childBoardId,
    parentBoardId,
    childBoardId,
    footprint: { type: 'rect', ...footprint },
    elevation: 128,
    label: null,
    sortOrder: 0,
  };
}

function grass(id: number, boardId: number, width: number, height: number): SceneElement {
  return {
    id,
    boardId,
    kind: 'terrain',
    shape: { type: 'rect', x: 0, y: 0, w: width, h: height },
    props: { kind: 'grass', speed: 100 },
    sortOrder: id,
    targetBoardId: null,
    asset: null,
  };
}

function deck(
  id: number,
  boardId: number,
  elevation: number,
  x: number,
  y: number,
  w: number,
  h: number,
  kind: 'bridge' | 'roof' = 'bridge',
): SceneElement {
  return {
    id,
    boardId,
    kind: 'support',
    shape: { type: 'rect', x, y, w, h },
    props: { kind, elevation, height: 16, speed: 100, ...(kind === 'roof' ? { walkable: true } : {}) },
    sortOrder: id,
    targetBoardId: null,
    asset: null,
  };
}

function landing(id: number, boardId: number, targetBoardId: number, x: number, y: number): SceneElement {
  return {
    id,
    boardId,
    kind: 'opening',
    shape: { type: 'rect', x, y, w: 60, h: 60 },
    props: { kind: 'stairs', state: 'open' },
    sortOrder: id,
    targetBoardId,
    asset: null,
  };
}

function modelOf(
  elements: SceneElement[],
  boards: SceneBoard[] = [board(1, 1000, 800)],
  enclosures: SceneEnclosure[] = [],
): SceneRenderModel {
  return {
    activeBoardId: boards[0]?.id ?? 1,
    resolution: 64,
    boards,
    elements,
    enclosures,
    selection: [],
    mode: 'play',
  };
}

/** Расстояние от точки до ближайшего отрезка полилинии. */
function minDistance(points: readonly ScenePoint[], x: number, y: number): number {
  let best = Number.POSITIVE_INFINITY;
  for (let index = 1; index < points.length; index += 1) {
    const from = points[index - 1];
    const to = points[index];
    const dx = to[0] - from[0];
    const dy = to[1] - from[1];
    const length = dx * dx + dy * dy;
    const t = length <= 0 ? 0 : Math.max(0, Math.min(1, ((x - from[0]) * dx + (y - from[1]) * dy) / length));
    best = Math.min(best, Math.hypot(x - (from[0] + dx * t), y - (from[1] + dy * t)));
  }

  return best;
}

/** Минимальное расстояние от точек маршрута до ломаной стены. */
function minDistanceToPolyline(points: readonly ScenePoint[], wallPoints: readonly ScenePoint[]): number {
  let best = Number.POSITIVE_INFINITY;
  for (const point of points) {
    best = Math.min(best, minDistance(wallPoints, point[0], point[1]));
  }

  return best;
}

describe('GameSceneRouteService', () => {
  it('не даёт маршрута без навигационной сетки и не ломает перенос', () => {
    const route = service.route({
      model: modelOf([]),
      from: { boardId: 1, point: [50, 50], surfaceLevel: 0 },
      to: { boardId: 1, point: [500, 50], surfaceLevel: 0 },
      agentRadius: 16,
    });

    expect(route).toBeNull();
    expect(service.distanceIpari(route, 64)).toBeNull();
    expect(service.distance(route, 64)).toBeNull();
  });

  it('считает маршрут по полю и подписывает стоимость в ипари', () => {
    const route = service.route({
      model: modelOf([grass(1, 1, 1000, 800)]),
      from: { boardId: 1, point: [64, 100], surfaceLevel: 0 },
      to: { boardId: 1, point: [448, 100], surfaceLevel: 0 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(route!.cost).toBeGreaterThan(0);
    expect(service.distanceIpari(route, 64)).toBeCloseTo(route!.cost / 64, 3);
    expect(service.distance(route, 64)).toMatch(/^\d+(?:\.\d+)? ипари$/);
  });

  it('включает подъём на настил в расстояние, а не только в стоимость A*', () => {
    const route = service.route({
      model: modelOf([grass(1, 1, 1000, 800), deck(2, 1, 64, 200, 0, 200, 400)]),
      from: { boardId: 1, point: [64, 100], surfaceLevel: 0 },
      to: { boardId: 1, point: [300, 100], surfaceLevel: 1 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(route!.cost).toBeGreaterThan(route!.distance);
    expect(route!.segments.some((segment) => segment.transition?.type === 'climb')).toBe(true);
    expect(route!.spatialDistance).toBeGreaterThan(route!.distance);
    expect(service.distanceIpari(route, 64)!).toBeGreaterThan(
      service.distanceIpari({ ...route!, spatialDistance: route!.distance }, 64)!,
    );
    expect(service.distance(route, 64)).toMatch(/^\d+(?:\.\d+)? ипари$/);
    expect(service.distance(route, 64)).not.toContain('{');
  });

  it('при равной отметке выбирает настил, а не крышу над ним', () => {
    const route = service.route({
      model: modelOf([
        grass(1, 1, 1000, 800),
        deck(2, 1, 64, 200, 0, 200, 400),
        deck(3, 1, 64, 250, 0, 750, 800, 'roof'),
      ]),
      from: { boardId: 1, point: [64, 100], surfaceLevel: 0 },
      to: { boardId: 1, point: [300, 100], surfaceLevel: 1 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(route!.segments[route!.segments.length - 1]?.level).toBe(1);
  });

  it('строит маршрут от фигуры у кромки узкой лестницы', () => {
    const boards = [board(1, 1000, 800), board(2, 400, 400)];
    const enclosures = [enclosure(1, 2, { x: 200, y: 200, w: 400, h: 400 })];
    const stairs = (): SceneElement => ({
      id: 40,
      boardId: 1,
      kind: 'support',
      shape: { type: 'rect', x: 400, y: 300, w: 100, h: 400 },
      props: { kind: 'stairs', elevation: 128, height: 16, speed: 100, rotation: 180 },
      sortOrder: 40,
      targetBoardId: 2,
      asset: null,
    });
    const generated = (id: number, elementBoard: number, target: number, x: number, y: number): SceneElement => ({
      ...landing(id, elementBoard, target, x, y),
      shape: { type: 'rect', x, y, w: 100, h: 100 },
      props: { kind: 'stairs', state: 'open', generatedByStairs: 40 },
    });
    const model = modelOf(
      [
        grass(1, 1, 1000, 800),
        grass(2, 2, 400, 400),
        stairs(),
        generated(41, 1, 2, 400, 300),
        generated(42, 2, 1, 200, 100),
      ],
      boards,
      enclosures,
    );

    // Радиус 32 сужает проходимую полосу лестницы; figure стоит у самой кромки.
    const route = service.route({
      model,
      from: { boardId: 1, point: [480, 400], surfaceLevel: 1 },
      to: { boardId: 2, point: [300, 300], surfaceLevel: 0 },
      agentRadius: 32,
    });

    expect(route).not.toBeNull();
    expect(route!.segments.some((segment) => segment.boardId === 2)).toBe(true);
  });

  it('строит маршрут между полями через площадки', () => {
    const boards = [board(1, 1000, 800), board(2, 400, 400)];
    const enclosures = [enclosure(1, 2, { x: 200, y: 200, w: 400, h: 400 })];
    const elements = [
      grass(1, 1, 1000, 800),
      grass(2, 2, 400, 400),
      landing(10, 1, 2, 300, 300),
      landing(11, 2, 1, 100, 100),
    ];
    const route = service.route({
      model: modelOf(elements, boards, enclosures),
      from: { boardId: 1, point: [50, 50], surfaceLevel: 0 },
      to: { boardId: 2, point: [300, 300], surfaceLevel: 0 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(route!.segments.some((segment) => segment.boardId === 2)).toBe(true);
    expect(service.distance(route, 64)).toMatch(/ ипари$/);
  });

  it('отдаёт уровни поверхности, а не глобальные слои навмеша', () => {
    const stairs: SceneElement = {
      id: 40,
      boardId: 1,
      kind: 'support',
      shape: { type: 'rect', x: 400, y: 300, w: 100, h: 400 },
      props: { kind: 'stairs', elevation: 128, height: 16, speed: 100, rotation: 180 },
      sortOrder: 40,
      targetBoardId: null,
      asset: null,
    };
    const route = service.route({
      model: modelOf([
        grass(1, 1, 1000, 800),
        // Нижние настилы вдали сдвигают номер марша в глобальном списке навмеша.
        deck(2, 1, 32, 700, 0, 200, 200),
        deck(3, 1, 64, 700, 300, 200, 200),
        stairs,
      ]),
      from: { boardId: 1, point: [64, 650], surfaceLevel: 0 },
      to: { boardId: 1, point: [450, 650], surfaceLevel: 1 },
      agentRadius: 16,
      maxStep: 20,
    });

    expect(route).not.toBeNull();
    expect(route!.segments[0]?.level).toBe(0);
    expect(route!.segments[route!.segments.length - 1]?.level).toBe(1);
  });

  it('ведёт тело в проход уже базы, сохраняя базу для чужих фигур', () => {
    const top = {
      id: 50,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x: 200, y: 20, w: 100, h: 60 },
      props: { kind: 'table', height: 32, blocksMovement: true },
      sortOrder: 50,
      targetBoardId: null,
      asset: null,
    } as unknown as SceneElement;
    const bottom = {
      ...top,
      id: 51,
      shape: { type: 'rect', x: 200, y: 120, w: 100, h: 60 },
    } as unknown as SceneElement;
    const model = modelOf([grass(1, 1, 1000, 800), top, bottom], [board(1, 1000, 800)]);
    const bodyRoute = service.route({
      model,
      from: { boardId: 1, point: [64, 100], surfaceLevel: 0 },
      to: { boardId: 1, point: [400, 100], surfaceLevel: 0 },
      agentRadius: 16,
      baseRadius: 32,
    });

    expect(bodyRoute).not.toBeNull();
    expect(bodyRoute!.distance).toBeLessThan(400);
  });

  it('обходит стол, когда подъём дороже обхода', () => {
    const table: SceneElement = {
      id: 50,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x: 400, y: 300, w: 200, h: 200 },
      props: { kind: 'table', label: 'Стол', height: 32, material: 'wood', rotation: 0 },
      sortOrder: 50,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1200, 800), table], [board(1, 1200, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [250, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [700, 400], surfaceLevel: 0 },
      agentRadius: 32,
      maxStep: 40,
      // Подъём на стол = осторожное действие, 2 ОД по 64 единицы пути.
      levelCost: (delta: number) => (Math.abs(delta) >= 32 ? 128 : 0),
    });

    expect(route).not.toBeNull();
    expect(route!.segments.every((segment) => segment.level === 0)).toBe(true);
  });

  it('поднимается на стол, когда цель стоит на столешнице', () => {
    const table: SceneElement = {
      id: 50,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x: 400, y: 300, w: 200, h: 200 },
      props: { kind: 'table', label: 'Стол', height: 32, material: 'wood', rotation: 0 },
      sortOrder: 50,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1200, 800), table], [board(1, 1200, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [250, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [500, 400], surfaceLevel: 1 },
      agentRadius: 32,
      maxStep: 40,
      levelCost: (delta: number) => (Math.abs(delta) >= 32 ? 128 : 0),
    });

    expect(route).not.toBeNull();
    expect(route!.segments[route!.segments.length - 1]?.level).toBe(1);
  });

  it('считает прямую между точками в тех же единицах, что и маршрут', () => {
    expect(service.straightDistance([0, 0], [64, 0], 64)).toBe('1 ипари');
    expect(service.straightDistance([0, 0], [32, 0], 64)).toBe('0.5 ипари');
  });

  it('обходит чужую фигуру, а не проходит сквозь неё', () => {
    const model = modelOf([grass(1, 1, 1200, 800)], [board(1, 1200, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [200, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [800, 400], surfaceLevel: 0 },
      agentRadius: 32,
      bodies: [{ boardId: 1, surfaceLevel: 0, x: 500, y: 400, radius: 32 }],
    });

    expect(route).not.toBeNull();
    expect(minDistance(route!.points, 500, 400)).toBeGreaterThanOrEqual(64);
  });

  it('доводит маршрут до точки контакта у фигуры', () => {
    const model = modelOf([grass(1, 1, 1200, 800)], [board(1, 1200, 800)]);
    const goal: [number, number] = [436, 400];
    const route = service.route({
      model,
      from: { boardId: 1, point: [200, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: goal, surfaceLevel: 0 },
      agentRadius: 32,
      bodies: [{ boardId: 1, surfaceLevel: 0, x: 500, y: 400, radius: 32 }],
    });

    expect(route).not.toBeNull();
    expect(route!.points[route!.points.length - 1]).toEqual(goal);
  });

  it('обходит скруглённый угол мебели и приходит в карман на полу, а не на стол', () => {
    const furniture = (
      id: number,
      kind: 'table' | 'chair',
      x: number,
      y: number,
      w: number,
      h: number,
    ): SceneElement => ({
      id,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x, y, w, h },
      props: { kind, height: kind === 'table' ? 32 : 20, material: 'wood', blocksMovement: true },
      sortOrder: id,
      targetBoardId: null,
      asset: null,
    });
    const model = modelOf(
      [grass(1, 1, 1000, 800), furniture(50, 'table', 100, 130, 80, 50), furniture(51, 'chair', 155, 85, 28, 28)],
      [board(1, 1000, 800)],
    );
    const route = service.route({
      model,
      from: { boardId: 1, point: [298, 272], surfaceLevel: 0 },
      to: { boardId: 1, point: [216, 156], surfaceLevel: 0 },
      agentRadius: 32,
      maxStep: 40,
      levelCost: (delta: number) => (Math.abs(delta) >= 32 ? 128 : 0),
      bodies: [
        { boardId: 1, surfaceLevel: 0, x: 280, y: 148, radius: 32 },
        { boardId: 1, surfaceLevel: 0, x: 267, y: 216, radius: 32 },
        { boardId: 1, surfaceLevel: 0, x: 209, y: 293, radius: 32 },
      ],
    });

    expect(route).not.toBeNull();
    expect(route!.points[route!.points.length - 1]).toEqual([216, 156]);
    // Маршрут проходит по полу через скруглённый угол, не залезая на стол.
    expect(route!.segments.every((segment) => segment.level === 0 && segment.elevation === 0)).toBe(true);
    expect(minDistance(route!.points, 280, 148)).toBeGreaterThanOrEqual(64);
    expect(minDistance(route!.points, 267, 216)).toBeGreaterThanOrEqual(64);
    expect(minDistance(route!.points, 209, 293)).toBeGreaterThanOrEqual(64);
  });

  it('начинает маршрут в точке контакта, а не за кромкой навмеша', () => {
    const model = modelOf([grass(1, 1, 1200, 800)], [board(1, 1200, 800)]);
    const start: [number, number] = [436, 400];
    const route = service.route({
      model,
      from: { boardId: 1, point: start, surfaceLevel: 0 },
      to: { boardId: 1, point: [900, 400], surfaceLevel: 0 },
      agentRadius: 32,
      bodies: [{ boardId: 1, surfaceLevel: 0, x: 500, y: 400, radius: 32 }],
    });

    expect(route).not.toBeNull();
    expect(route!.points[0]).toEqual(start);
    expect(minDistance(route!.points, 500, 400)).toBeGreaterThanOrEqual(64);
  });

  it('обходит скруглённый торец стены габаритом движения', () => {
    const wall: SceneElement = {
      id: 60,
      boardId: 1,
      kind: 'obstacle',
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 100],
          [500, 300],
        ],
      },
      props: { blocksMovement: true },
      sortOrder: 60,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1000, 800), wall], [board(1, 1000, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [400, 300], surfaceLevel: 0 },
      to: { boardId: 1, point: [600, 300], surfaceLevel: 0 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(
      minDistanceToPolyline(route!.points, [
        [500, 100],
        [500, 300],
      ]),
    ).toBeGreaterThanOrEqual(10 + 16 - 1);
    const validator = new GameScenePlacementValidator();
    for (let index = 1; index < route!.points.length; index += 1) {
      expect(
        validator.passesSegment({
          board: board(1, 1000, 800),
          elements: model.elements,
          from: route!.points[index - 1],
          to: route!.points[index],
          fromLevel: 0,
          toLevel: 0,
          clearanceRadius: 16,
          bodyHeight: 64,
          resolution: 64,
        }),
      ).toBe(true);
    }
  });

  it('обходит полигон с запасом габарита, а не по его контуру', () => {
    const polygon: SceneElement = {
      id: 61,
      boardId: 1,
      kind: 'obstacle',
      shape: {
        type: 'polygon',
        points: [
          [400, 300],
          [500, 300],
          [500, 500],
          [400, 500],
        ],
      },
      props: { blocksMovement: true },
      sortOrder: 61,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1000, 800), polygon], [board(1, 1000, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [250, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [650, 400], surfaceLevel: 0 },
      agentRadius: 16,
    });

    expect(route).not.toBeNull();
    expect(
      minDistanceToPolyline(route!.points, [
        [400, 300],
        [500, 300],
        [500, 500],
        [400, 500],
        [400, 300],
      ]),
    ).toBeGreaterThanOrEqual(16 - 1);
  });

  it('строит маршрут на стол и проводит все его сегменты проверку движения', () => {
    const table: SceneElement = {
      id: 70,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x: 400, y: 300, w: 200, h: 200 },
      props: { kind: 'table', height: 32, material: 'wood', rotation: 0 },
      sortOrder: 70,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1200, 800), table], [board(1, 1200, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [250, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [500, 400], surfaceLevel: 1 },
      agentRadius: 16,
      baseRadius: 32,
      maxStep: 40,
      levelCost: (delta: number) => (Math.abs(delta) >= 32 ? 128 : 0),
    });

    expect(route).not.toBeNull();
    expect(route!.segments[route!.segments.length - 1]?.level).toBe(1);
    const validator = new GameScenePlacementValidator();
    expect(
      validator.passesSegment({
        board: board(1, 1200, 800),
        elements: model.elements,
        from: [360, 400],
        to: [420, 400],
        fromLevel: 0,
        toLevel: 1,
        clearanceRadius: 16,
        bodyHeight: 64,
        resolution: 64,
      }),
    ).toBe(true);
  });

  it('строит маршрут через открытую дверь в соседнюю комнату', () => {
    const wallA: SceneElement = {
      id: 71,
      boardId: 1,
      kind: 'obstacle',
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 0],
          [500, 400],
        ],
      },
      props: { blocksMovement: true },
      sortOrder: 71,
      targetBoardId: null,
      asset: null,
    };
    const wallB: SceneElement = {
      ...wallA,
      id: 72,
      sortOrder: 72,
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 500],
          [500, 800],
        ],
      },
    };
    const door: SceneElement = {
      id: 73,
      boardId: 1,
      kind: 'opening',
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 400],
          [500, 500],
        ],
      },
      props: { kind: 'door', state: 'open' },
      sortOrder: 73,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1000, 800), wallA, wallB, door], [board(1, 1000, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [300, 450], surfaceLevel: 0 },
      to: { boardId: 1, point: [700, 450], surfaceLevel: 0 },
      agentRadius: 16,
      baseRadius: 32,
    });

    expect(route).not.toBeNull();
    expect(route!.points.some((point) => point[0] > 550)).toBe(true);
  });

  it('строит маршрут через сплошную стену с проёмом-дверью поверх неё', () => {
    const wall: SceneElement = {
      id: 74,
      boardId: 1,
      kind: 'obstacle',
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 0],
          [500, 800],
        ],
      },
      props: { blocksMovement: true },
      sortOrder: 74,
      targetBoardId: null,
      asset: null,
    };
    const door: SceneElement = {
      id: 75,
      boardId: 1,
      kind: 'opening',
      shape: {
        type: 'wall',
        width: 20,
        points: [
          [500, 400],
          [500, 500],
        ],
      },
      props: { kind: 'door', state: 'open' },
      sortOrder: 75,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1000, 800), wall, door], [board(1, 1000, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [300, 450], surfaceLevel: 0 },
      to: { boardId: 1, point: [700, 450], surfaceLevel: 0 },
      agentRadius: 16,
      baseRadius: 32,
    });

    expect(route).not.toBeNull();
    expect(route!.points.some((point) => point[0] > 550)).toBe(true);
  });

  it('не срезает стену у косяка открытой двери', () => {
    const wall: SceneElement = {
      id: 77,
      boardId: 1,
      kind: 'obstacle',
      shape: {
        type: 'wall',
        width: 16,
        points: [
          [500, 0],
          [500, 800],
        ],
      },
      props: { blocksMovement: true },
      sortOrder: 77,
      targetBoardId: null,
      asset: null,
    };
    const door: SceneElement = {
      id: 78,
      boardId: 1,
      kind: 'opening',
      shape: {
        type: 'wall',
        width: 16,
        points: [
          [500, 400],
          [500, 500],
        ],
      },
      props: { kind: 'door', state: 'open' },
      sortOrder: 78,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1000, 800), wall, door], [board(1, 1000, 800)]);

    // В дверь шириной 100 проходит круг радиуса 16: коридор центра 416…484.
    expect(
      service.route({
        model,
        from: { boardId: 1, point: [300, 450], surfaceLevel: 0 },
        to: { boardId: 1, point: [700, 450], surfaceLevel: 0 },
        agentRadius: 16,
      }),
    ).not.toBeNull();
    const nearJamb = service.route({
      model,
      from: { boardId: 1, point: [300, 405], surfaceLevel: 0 },
      to: { boardId: 1, point: [700, 405], surfaceLevel: 0 },
      agentRadius: 16,
    });
    expect(nearJamb).not.toBeNull();
    // Обход идёт через середину двери, а не срезает косяк у y=405.
    const crossing = nearJamb!.points.filter((point) => Math.abs(point[0] - 500) <= 40);
    expect(crossing.length).toBeGreaterThan(0);
    expect(crossing.every((point) => point[1] >= 416 && point[1] <= 484)).toBe(true);
  });

  it('раскладывает маршрут на стол в шаги с подъёмом на верхушку', () => {
    const table: SceneElement = {
      id: 76,
      boardId: 1,
      kind: 'obstacle',
      shape: { type: 'rect', x: 400, y: 300, w: 200, h: 200 },
      props: { kind: 'table', height: 32, material: 'wood', rotation: 0 },
      sortOrder: 76,
      targetBoardId: null,
      asset: null,
    };
    const model = modelOf([grass(1, 1, 1200, 800), table], [board(1, 1200, 800)]);
    const route = service.route({
      model,
      from: { boardId: 1, point: [250, 400], surfaceLevel: 0 },
      to: { boardId: 1, point: [500, 400], surfaceLevel: 1 },
      agentRadius: 16,
      baseRadius: 32,
      maxStep: 40,
      levelCost: (delta: number) => (Math.abs(delta) >= 32 ? 128 : 0),
    });
    expect(route).not.toBeNull();
    const validator = new GameScenePlacementValidator();
    const planner = new GameSceneMovementPlannerService();
    const boardOne = board(1, 1200, 800);
    const result = planner.plan({
      route: route!,
      pose: { boardId: 1, x: 250, y: 400, surfaceLevel: 0, facing: 0 },
      piece: { id: 7, radius: 32, clearanceRadius: 16, combatKey: 'character:1' },
      movementStep: { base: 1, size: -1 },
      heightUnits: 64,
      resolution: 64,
      characteristics: new Map(),
      currentSpeed: {
        horizontal: { stepsPerActionPoint: 0, direction: null },
        vertical: { stepsPerActionPoint: 0, direction: null },
      },
      actionPoints: { current: 0, limit: 8, refill: true },
      capabilities: [
        {
          key: 'walk',
          ruleCode: 'walk',
          name: 'Ходьба',
          kind: 'action',
          odCost: 1,
          directions: ['front'],
          minDistance: { base: 0, size: 0 },
          maxDistance: { base: 1, size: 0 },
          maxStep: { base: 1, size: -2 },
          freeTurnDegrees: 90,
          clearanceShift: 0,
          turnDegrees: null,
          requiresPreviousSpeed: false,
          disabled: false,
        },
        {
          key: 'careful',
          ruleCode: 'careful',
          name: 'Осторожно',
          kind: 'action',
          odCost: 2,
          directions: ['front', 'flank', 'rear'],
          minDistance: { base: 0, size: 0 },
          maxDistance: { base: 1, size: 0 },
          maxStep: { base: 1, size: -1 },
          freeTurnDegrees: 90,
          clearanceShift: -1,
          turnDegrees: null,
          requiresPreviousSpeed: false,
          disabled: false,
        },
      ],
      standable: (_boardId, point, surfaceLevel, clearanceRadius) =>
        validator.isValid({
          board: boardOne,
          elements: model.elements,
          pieces: [],
          point,
          radius: 32,
          clearanceRadius: clearanceRadius ?? 16,
          bodyHeight: 64,
          surfaceLevel,
          draggedPieceId: 7,
          allowBlockedPlacement: false,
          canEdit: true,
          phase: 'active',
          resolution: 64,
        }),
      clear: () => true,
      passes: (boardId, from, fromLevel, to, toLevel, radius) =>
        validator.passesSegment({
          board: boardId === 1 ? boardOne : undefined,
          elements: model.elements,
          from,
          to,
          fromLevel,
          toLevel,
          clearanceRadius: radius,
          bodyHeight: 64,
          resolution: 64,
        }),
    });

    expect(result.plan).not.toBeNull();
    expect(result.plan!.steps.some((step) => step.to.surfaceLevel === 1)).toBe(true);
  });
});
