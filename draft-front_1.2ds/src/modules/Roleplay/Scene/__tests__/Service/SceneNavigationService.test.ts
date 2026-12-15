import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneElementKind } from '@/modules/Roleplay/Scene/Enum/SceneElementKind';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SCENE_NAVIGATION } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_NAVIGATION';
import { SceneNavigationService } from '@/modules/Roleplay/Scene/Service/SceneNavigationService';

const board: SceneBoard = {
  id: 1,
  name: 'Поле',
  sortOrder: 0,
  baseFile: null,
  boundWidth: 1000,
  boundHeight: 800,
  occupancyCell: 16,
  zQuantum: 16,
  gridStep: 32,
};

const element = (
  id: number,
  kind: SceneElementKind,
  shape: SceneShape,
  props: SceneElementProps = {},
  sortOrder = id,
): SceneElement => ({
  id,
  boardId: 1,
  kind,
  shape,
  props,
  sortOrder,
  targetBoardId: null,
  asset: null,
});

const grass = (): SceneElement =>
  element(1, 'terrain', { type: 'rect', x: 0, y: 0, w: 1000, h: 800 }, { kind: 'grass', speed: 100 }, 0);

const rect = (
  id: number,
  kind: SceneElementKind,
  x: number,
  y: number,
  w: number,
  h: number,
  props: SceneElementProps,
  sortOrder = id,
): SceneElement => element(id, kind, { type: 'rect', x, y, w, h }, props, sortOrder);

const near = (point: ScenePoint, x: number, y: number, radius: number): boolean =>
  Math.hypot(point[0] - x, point[1] - y) <= radius;

const crossesRect = (points: ScenePoint[], x: number, y: number, width: number, height: number): boolean => {
  for (let index = 1; index < points.length; index += 1) {
    const from = points[index - 1];
    const to = points[index];
    const length = Math.hypot(to[0] - from[0], to[1] - from[1]);
    const steps = Math.max(1, Math.ceil(length / 5));
    for (let sample = 0; sample <= steps; sample += 1) {
      const t = sample / steps;
      const px = from[0] + (to[0] - from[0]) * t;
      const py = from[1] + (to[1] - from[1]) * t;
      if (px >= x && px <= x + width && py >= y && py <= y + height) {
        return true;
      }
    }
  }

  return false;
};

/** Расстояние от точки до ближайшего отрезка полилинии. */
const minDistance = (points: ScenePoint[], x: number, y: number): number => {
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
};

describe('SceneNavigationService', () => {
  const service = new SceneNavigationService();
  const options = { agentRadius: 10 };

  it('строит маршрут по открытому лугу', () => {
    const route = service.route(board, [grass()], 64, [100, 100], [900, 700], options);

    expect(route).not.toBeNull();
    expect(route?.points[0]).toEqual([100, 100]);
    expect(route?.points[route.points.length - 1]).toEqual([900, 700]);
    expect(route?.distance).toBeGreaterThanOrEqual(1000);
    expect(route?.cost).toBeGreaterThan(0);
  });

  it('ведёт маршрут через проём в стене', () => {
    const elements = [
      grass(),
      rect(2, 'obstacle', 500, 0, 20, 300, { blocksMovement: true, blocksVision: true }),
      rect(3, 'obstacle', 500, 500, 20, 300, { blocksMovement: true, blocksVision: true }),
    ];
    const route = service.route(board, elements, 64, [200, 400], [800, 400], options);

    expect(route).not.toBeNull();
    expect(route).not.toBeNull();
    expect(crossesRect(route?.points ?? [], 500, 300, 20, 200)).toBe(true);
  });

  it('предпочитает мост реке и считает его дешевле', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const bridge = rect(3, 'support', 450, 300, 100, 200, { kind: 'bridge', speed: 150 }, 20);
    const withoutBridge = service.route(board, [grass(), water], 64, [200, 400], [800, 400], options);
    const withBridge = service.route(board, [grass(), water, bridge], 64, [200, 400], [800, 400], options);

    expect(withoutBridge).not.toBeNull();
    expect(withBridge).not.toBeNull();
    expect(withBridge).not.toBeNull();
    expect(crossesRect(withBridge?.points ?? [], 450, 300, 100, 200)).toBe(true);
    expect(withBridge?.cost).toBeLessThan(withoutBridge?.cost ?? Number.POSITIVE_INFINITY);
  });

  it('пол поверх воды считается своей поверхностью, а не водой', () => {
    const water = rect(2, 'terrain', 0, 0, 1000, 800, { kind: 'water', speed: 20, depth: 96 }, 10);
    const floor = rect(3, 'terrain', 300, 300, 400, 200, { kind: 'wood', speed: 120, overWater: true }, 20);
    const route = service.route(board, [water, floor], 64, [350, 400], [650, 400], options);

    expect(route).not.toBeNull();
    expect(route!.cost).toBeLessThan(route!.distance * 1.1);
  });

  it('не срезает через воду, если мост дешевле', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    // Мост поперёк реки: короткие стороны лежат на берегах, перила — вдоль
    // течения. Маршрут входит с торца и не задевает перила.
    const bridge = rect(3, 'support', 450, 410, 100, 80, { kind: 'bridge', speed: 150 }, 20);
    const options = { agentRadius: 10 };
    const withBridge = service.route(board, [grass(), water, bridge], 64, [200, 450], [800, 450], options);
    const withoutBridge = service.route(board, [grass(), water], 64, [200, 450], [800, 450], options);

    expect(withBridge).not.toBeNull();
    expect(withoutBridge).not.toBeNull();
    expect(withBridge?.cost).toBeLessThan(withoutBridge?.cost ?? Number.POSITIVE_INFINITY);
    expect(crossesRect(withBridge?.points ?? [], 450, 410, 100, 80)).toBe(true);

    const inWaterOutsideBridge = (withBridge?.points ?? []).some((point, index, points) => {
      if (index === 0) return false;
      const from = points[index - 1];
      const length = Math.hypot(point[0] - from[0], point[1] - from[1]);
      const steps = Math.max(1, Math.ceil(length / 5));
      for (let sample = 0; sample <= steps; sample += 1) {
        const t = sample / steps;
        const x = from[0] + (point[0] - from[0]) * t;
        const y = from[1] + (point[1] - from[1]) * t;
        if (x >= 450 && x <= 550 && (y < 410 || y > 490)) return true;
      }

      return false;
    });
    expect(inWaterOutsideBridge).toBe(false);
  });

  it('не пропускает агента в щель уже его диаметра', () => {
    const elements = [
      grass(),
      rect(2, 'obstacle', 500, 0, 20, 390, { blocksMovement: true, blocksVision: true }),
      rect(3, 'obstacle', 500, 410, 20, 390, { blocksMovement: true, blocksVision: true }),
    ];
    const route = service.route(board, elements, 64, [200, 400], [800, 400], options);

    expect(route).toBeNull();
  });

  it('пересекает мост по середине, а не через дальний угол', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const bridge = rect(3, 'support', 400, 450, 200, 100, { kind: 'bridge', speed: 150 }, 20);
    const route = service.route(board, [grass(), water, bridge], 64, [300, 500], [700, 500], options);

    expect(route).not.toBeNull();
    // Вход и выход — по коротким сторонам; через перила у дальнего угла не
    // лезем, маршрут идёт серединой настила.
    const crossesMiddle = route?.points.some(
      (point) => point[1] >= 480 && point[1] <= 520 && point[0] >= 400 && point[0] <= 600,
    );
    expect(crossesMiddle).toBe(true);
    expect(route?.points.some((point) => near(point, 600, 450, 16))).toBe(false);
  });

  it('не срезает через длинный разрез триангуляции у выреза', () => {
    const large: SceneBoard = { ...board, boundWidth: 2000, boundHeight: 2000 };
    const largeGrass = element(
      1,
      'terrain',
      { type: 'rect', x: 0, y: 0, w: 2000, h: 2000 },
      { kind: 'grass', speed: 100 },
      0,
    );
    const tree = element(
      2,
      'decor',
      { type: 'point', x: 1000, y: 1000 },
      { scale: 420, baseRadius: 30, label: 'Дерево' },
      10,
    );
    const route = new SceneNavigationService().route(large, [largeGrass, tree], 64, [600, 1000], [1400, 1000], {
      agentRadius: 35.2,
    });

    expect(route).not.toBeNull();
    // Прямая 800; обход ствола добавляет немного, а разрез к углу поля — сотни.
    expect(route?.distance).toBeLessThan(950);
  });

  it('пересобирает сетку при смене радиуса основания', () => {
    const tree = element(
      2,
      'decor',
      { type: 'point', x: 500, y: 400 },
      { scale: 420, baseRadius: 30, label: 'Дерево' },
      10,
    );
    const wide = service.route(board, [grass(), tree], 64, [400, 400], [600, 400], options);
    const narrow = service.route(
      board,
      [grass(), { ...tree, props: { ...tree.props, baseRadius: 2 } }],
      64,
      [400, 400],
      [600, 400],
      options,
    );

    expect(wide).not.toBeNull();
    expect(narrow).not.toBeNull();
    expect(narrow?.distance).toBeLessThan(wide?.distance ?? 0);
  });

  it('обходит полигон основания с запасом тела', () => {
    const boulder = element(
      2,
      'decor',
      { type: 'point', x: 500, y: 400 },
      {
        footprint: {
          shape: 'polygon',
          points: [
            [-60, -60],
            [60, -60],
            [60, 60],
            [-60, 60],
          ],
        },
        speed: 0,
        label: 'Валун',
      },
      10,
    );
    const route = service.route(board, [grass(), boulder], 64, [400, 400], [600, 400], options);

    expect(route).not.toBeNull();
    expect(route?.points.some((point) => near(point, 500, 400, 60))).toBe(false);
    expect(route?.distance).toBeGreaterThan(200);
  });

  it('не вычитает проходимый декор из навмеша', () => {
    const grassTuft = element(
      2,
      'decor',
      { type: 'point', x: 500, y: 400 },
      {
        footprint: {
          shape: 'polygon',
          points: [
            [-60, -60],
            [60, -60],
            [60, 60],
            [-60, 60],
          ],
        },
        speed: 100,
        blocksVision: false,
        label: 'Куст',
      },
      10,
    );
    const route = service.route(board, [grass(), grassTuft], 64, [400, 400], [600, 400], options);

    expect(route).not.toBeNull();
    expect(route?.distance).toBeLessThan(210);
  });

  it('обходит основание декора', () => {
    const tree = element(2, 'decor', { type: 'point', x: 500, y: 400 }, { scale: 420, label: 'Валун' });
    const route = service.route(board, [grass(), tree], 64, [400, 400], [600, 400], options);

    expect(route).not.toBeNull();
    expect(route?.points.some((point) => near(point, 500, 400, 40))).toBe(false);
    expect(route?.distance).toBeGreaterThan(200);
  });

  it('обходит основание коротким крюком, а не через угол поля', () => {
    const tree = element(2, 'decor', { type: 'point', x: 700, y: 400 }, { scale: 420, label: 'Дерево' }, 10);
    const route = service.route(board, [grass(), tree], 64, [300, 430], [900, 370], options);
    const straight = Math.hypot(600, -60);

    expect(route).not.toBeNull();
    // Обход круга радиусом около 90 добавляет немного; крюк к углу поля — втрое.
    expect(route?.distance).toBeLessThan(straight * 1.5);
  });

  it('не считает кромку выреза дорогой через препятствие', () => {
    const tree = element(2, 'decor', { type: 'point', x: 500, y: 400 }, { scale: 420, label: 'Дерево' }, 10);
    const route = service.route(board, [grass(), tree], 64, [400, 400], [600, 400], options);

    expect(route).not.toBeNull();
    // Путь по кромке обрезки идёт по траве, а не по «непроходимой» цене.
    expect(route?.cost).toBeLessThan((route?.distance ?? 0) * 1.5);
  });

  it('обходит ствол с зазором тела, а не кольца', () => {
    const tree = element(
      2,
      'decor',
      { type: 'point', x: 500, y: 400 },
      { scale: 420, baseRadius: 10, label: 'Дерево' },
      10,
    );
    // Радиус по умолчанию — тело 0.3 ипари, а не кольцо.
    const route = service.route(board, [grass(), tree], 64, [300, 400], [700, 400]);

    expect(route).not.toBeNull();
    const trunk = 64 * 4.2 * 0.1;
    const body = 64 * 0.3;
    const clearance = minDistance(route?.points ?? [], 500, 400);
    // Ствол не задет, но и «база» 0.55 ипари не огибается.
    expect(clearance).toBeGreaterThan(trunk);
    expect(clearance).toBeLessThan(trunk + body + 8);
  });

  it('настил ниже шага остаётся полом, а не уровнем', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const bridge = rect(3, 'support', 450, 300, 100, 100, { kind: 'bridge', speed: 150, elevation: 16 }, 20);
    const route = service.route(board, [grass(), water, bridge], 64, [200, 350], [800, 350], options);

    expect(route).not.toBeNull();
    expect(route?.segments.every((segment) => segment.level === 0)).toBe(true);
    expect(crossesRect(route?.points ?? [], 450, 300, 100, 100)).toBe(true);
  });

  it('ведёт по приподнятому настилу с подъёмом и спуском', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    // 0.75 ипари: выше шага, но в пределах подъёма; зазор под настилом мал.
    const bridge = rect(
      3,
      'support',
      450,
      300,
      100,
      100,
      { kind: 'bridge', speed: 150, elevation: 48, height: 16 },
      20,
    );
    const route = service.route(board, [grass(), water, bridge], 64, [200, 350], [800, 350], options);
    const waterOnly = service.route(board, [grass(), water], 64, [200, 350], [800, 350], options);

    expect(route).not.toBeNull();
    expect(route?.segments.some((segment) => segment.level === 1)).toBe(true);
    expect(crossesRect(route?.points ?? [], 450, 300, 100, 100)).toBe(true);
    expect(route?.cost).toBeLessThan(waterOnly?.cost ?? Number.POSITIVE_INFINITY);
  });

  it('пропускает под высоким настилом и не пускает на него без съезда', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    // 1.56 ипари: зазор 1.31 ипари — под мостом пройти можно, но подъём
    // выше порога, поэтому настил без съезда недоступен.
    const bridge = rect(
      3,
      'support',
      450,
      300,
      100,
      100,
      { kind: 'bridge', speed: 150, elevation: 100, height: 16 },
      20,
    );
    const route = service.route(board, [grass(), water, bridge], 64, [200, 350], [800, 350], options);

    expect(route).not.toBeNull();
    expect(route?.segments.every((segment) => segment.level === 0)).toBe(true);
    expect(crossesRect(route?.points ?? [], 450, 300, 100, 100)).toBe(true);
    expect(route?.segments.some((segment) => segment.covered)).toBe(true);
    // Закрыт только кусок под настилом, остальной маршрут открыт.
    expect(route?.segments.some((segment) => !segment.covered)).toBe(true);
  });

  it('пересобирает сетку при смене высоты настила', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const flat = rect(3, 'support', 450, 300, 100, 100, { kind: 'bridge', speed: 150, elevation: 0 }, 20);
    const raised = rect(3, 'support', 450, 300, 100, 100, { kind: 'bridge', speed: 150, elevation: 48 }, 20);
    const cached = new SceneNavigationService();

    const first = cached.route(board, [grass(), water, flat], 64, [200, 350], [800, 350], options);
    const second = cached.route(board, [grass(), water, raised], 64, [200, 350], [800, 350], options);

    expect(first?.segments.every((segment) => segment.level === 0)).toBe(true);
    expect(second?.segments.some((segment) => segment.level === 1)).toBe(true);
  });

  it('ведёт на проходимую крышу по внутренней лестнице и оставляет интерьер под ней', () => {
    // Крыша на два ипари: подъём выше порога, поэтому без лестницы на неё не
    // попасть, а спуститься с кромки можно. Марш стоит внутри дома: верхний
    // торец упирается в крышу, а не в её край.
    const roof = rect(
      2,
      'support',
      600,
      300,
      200,
      100,
      { kind: 'roof', speed: 100, elevation: 128, height: 16, walkable: true },
      20,
    );
    const stairs = rect(
      3,
      'support',
      640,
      340,
      120,
      40,
      { kind: 'stairs', speed: 100, elevation: 128, height: 16 },
      15,
    );
    const withoutStairs = service.route(board, [grass(), roof], 64, [300, 350], [710, 370], options);
    const withStairs = service.route(board, [grass(), roof, stairs], 64, [300, 350], [710, 370], options);
    const underRoof = service.route(board, [grass(), roof], 64, [300, 350], [710, 370], {
      ...options,
      toLevel: 0,
    });

    expect(withoutStairs).toBeNull();
    expect(withStairs).not.toBeNull();
    expect(withStairs?.segments.some((segment) => segment.level > 0)).toBe(true);
    expect(crossesRect(withStairs?.points ?? [], 640, 340, 120, 40)).toBe(true);

    // Интерьер под крышей остаётся проходимым: крыша — настил над полом.
    expect(underRoof).not.toBeNull();
    expect(underRoof?.segments.every((segment) => segment.level === 0)).toBe(true);
  });

  it('съезд соединяет землю с высоким настилом', () => {
    // Настил выше порога подъёма: без съезда на него не попасть.
    const deck = rect(2, 'support', 600, 300, 200, 100, { kind: 'bridge', speed: 150, elevation: 100, height: 16 }, 20);
    const ramp = rect(3, 'support', 450, 320, 150, 60, { kind: 'ramp', speed: 150, elevation: 100, height: 16 }, 15);
    const withoutRamp = service.route(board, [grass(), deck], 64, [300, 350], [700, 350], options);
    const withRamp = service.route(board, [grass(), deck, ramp], 64, [300, 350], [700, 350], options);

    expect(withoutRamp).toBeNull();
    expect(withRamp).not.toBeNull();
    expect(withRamp?.segments.some((segment) => segment.level > 0)).toBe(true);
    expect(crossesRect(withRamp?.points ?? [], 450, 320, 150, 60)).toBe(true);
    // Съезд — постепенный подъём, а не спуск с кромки.
    expect(withRamp?.segments.some((segment) => segment.transition?.type === 'drop')).toBe(false);
  });

  it('перелезает через перила только с доплатой и обходит их по торцу', () => {
    // Настил во всю доску: торцы за краем поля, поэтому единственный путь
    // с юга на север — через перила. Перила выше настила на 0.5 ипари.
    const bridge = rect(2, 'support', -1000, 350, 3000, 100, { kind: 'bridge', speed: 150 }, 20);
    const across = service.route(board, [grass(), bridge], 64, [500, 500], [500, 300], options);
    const along = service.route(board, [grass(), bridge], 64, [50, 400], [950, 400], options);

    expect(across).not.toBeNull();
    expect(across?.segments.some((segment) => segment.level > 0)).toBe(true);
    expect(across?.segments.some((segment) => segment.transition?.type === 'climb')).toBe(true);
    // Обратно с перил — спуск, а не второй подъём.
    expect(across?.segments.some((segment) => segment.transition?.type === 'drop')).toBe(true);

    // Вдоль настила маршрут остаётся внутри и перил не касается.
    expect(along).not.toBeNull();
    expect(along?.segments.every((segment) => segment.level === 0)).toBe(true);
  });

  it('личный предел шага отсекает высокое звено', () => {
    const bridge = rect(2, 'support', -1000, 350, 3000, 100, { kind: 'bridge', speed: 150 }, 20);
    const low = service.route(board, [grass(), bridge], 64, [500, 500], [500, 300], {
      ...options,
      maxStep: 16,
    });
    const high = service.route(board, [grass(), bridge], 64, [500, 500], [500, 300], {
      ...options,
      maxStep: 40,
    });

    expect(low).toBeNull();
    expect(high).not.toBeNull();
  });

  it('поднимает перила лестницы над маршем только по свойству', () => {
    // Марш вдоль x: низкий конец у x=600, высокий у x=760. В середине марша
    // верхняя полоса перил лежит на высоте половины подъёма плюс 0.5 ипари.
    const stair = (railing: boolean): SceneElement =>
      rect(3, 'support', 600, 300, 160, 100, { kind: 'stairs', speed: 100, elevation: 128, height: 16, railing }, 15);
    const withRails = service.build(board, [grass(), stair(true)], 64, options);
    const without = service.build(board, [grass(), stair(false)], 64, options);
    if (withRails === null || without === null) {
      throw new Error('ожидалась сетка навигации');
    }

    // Перила — отдельные треугольники на высоте марша плюс 0.5 ипари.
    const raised = (mesh: { triangles: { rail: boolean; surface: string; elevation: number }[] }): number =>
      mesh.triangles.filter((triangle) => triangle.rail && triangle.surface === 'stairs' && triangle.elevation > 65)
        .length;

    expect(raised(withRails)).toBeGreaterThan(0);
    expect(raised(without)).toBe(0);
  });

  it('находит все уровни под точкой', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const bridge = rect(
      3,
      'support',
      450,
      300,
      100,
      100,
      { kind: 'bridge', speed: 150, elevation: 100, height: 16 },
      20,
    );
    const mesh = service.build(board, [grass(), water, bridge], 64, options);
    if (mesh === null) {
      throw new Error('ожидалась сетка навигации');
    }

    const levels = service.levelsAt(mesh, [500, 350]);
    expect(levels.map((level) => level.level)).toEqual([1, 0]);
    expect(service.levelsAt(mesh, [200, 350]).map((level) => level.level)).toEqual([0]);
  });

  it('несёт вид поверхности для подписи уровня крыши и лестницы', () => {
    const roof = rect(
      2,
      'support',
      600,
      300,
      200,
      100,
      { kind: 'roof', speed: 100, elevation: 128, height: 16, walkable: true },
      20,
    );
    const stairs = rect(
      3,
      'support',
      640,
      340,
      120,
      40,
      { kind: 'stairs', speed: 100, elevation: 128, height: 16 },
      15,
    );
    const mesh = service.build(board, [grass(), roof, stairs], 64, options);
    if (mesh === null) {
      throw new Error('ожидалась сетка навигации');
    }

    const levels = service.levelsAt(mesh, [620, 350]);
    expect(levels.find((level) => level.surface === 'roof')?.elevation).toBe(128);
    // Под люком крыши уже нет: там верхний уровень — марш, иначе с крыши
    // нельзя было бы спуститься.
    const hatch = service.levelsAt(mesh, [700, 350]);
    expect(hatch.some((level) => level.surface === 'roof')).toBe(false);
    expect(hatch.find((level) => level.surface === 'stairs')?.elevation).toBe(128);

    const roofLevel = levels.find((level) => level.surface === 'roof')?.level ?? 0;
    const stairsLevel = hatch.find((level) => level.surface === 'stairs')?.level ?? 0;
    const descent = service.route(board, [grass(), roof, stairs], 64, [620, 350], [700, 350], {
      ...options,
      fromLevel: roofLevel,
      toLevel: stairsLevel,
    });
    const ground = service.route(board, [grass(), roof, stairs], 64, [700, 350], [620, 350], {
      ...options,
      fromLevel: stairsLevel,
      toLevel: 0,
    });
    expect(descent).not.toBeNull();
    expect(descent?.segments.some((segment) => segment.level === stairsLevel)).toBe(true);
    expect(ground).not.toBeNull();
    expect(ground?.segments[ground.segments.length - 1].level).toBe(0);
  });

  it('ведёт по указанному уровню цели', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20 }, 10);
    const bridge = rect(
      3,
      'support',
      450,
      300,
      100,
      100,
      { kind: 'bridge', speed: 150, elevation: 100, height: 16 },
      20,
    );
    const under = service.route(board, [grass(), water, bridge], 64, [200, 350], [800, 350], {
      ...options,
      toLevel: 0,
    });
    const onDeck = service.route(board, [grass(), water, bridge], 64, [200, 350], [800, 350], {
      ...options,
      toLevel: 1,
    });

    expect(under).not.toBeNull();
    expect(under?.segments.every((segment) => segment.level === 0)).toBe(true);
    expect(onDeck).toBeNull();
  });

  it('делает мост над врезанным руслом уровнем, а воду под ним — проходимой', () => {
    const water = rect(2, 'terrain', 450, 0, 100, 800, { kind: 'water', speed: 20, depth: 96 }, 10);
    const bridge = rect(3, 'support', 400, 300, 200, 100, { kind: 'bridge', speed: 150, elevation: 0, height: 16 }, 20);
    const elements = [grass(), water, bridge];
    const mesh = service.build(board, elements, 64, options);
    if (mesh === null) {
      throw new Error('ожидалась сетка навигации');
    }

    // На мосту два уровня: настил и вода под ним.
    expect(service.levelsAt(mesh, [500, 350]).map((level) => level.level)).toEqual([1, 0]);
    expect(service.levelsAt(mesh, [200, 350]).map((level) => level.level)).toEqual([0]);

    // Под настилом вода остаётся проходимой: маршрут идёт по уровню 0.
    const under = service.route(board, elements, 64, [500, 320], [500, 380], {
      ...options,
      fromLevel: 0,
      toLevel: 0,
    });
    expect(under).not.toBeNull();
    expect(under?.segments.every((segment) => segment.level === 0)).toBe(true);

    // На настил можно войти с берега и идти по уровню 1.
    const onDeck = service.route(board, elements, 64, [300, 350], [500, 350], {
      ...options,
      toLevel: 1,
    });
    expect(onDeck).not.toBeNull();
    expect(onDeck?.segments.some((segment) => segment.level === 1)).toBe(true);
  });

  it('спускает с торца настила, но не поднимает обратно', () => {
    // 1.4 ипари: спуск в пределах dropIpari, подъём выше climbIpari.
    const deck = rect(2, 'support', 450, 300, 100, 100, { kind: 'bridge', speed: 150, elevation: 90, height: 16 }, 20);
    const down = service.route(board, [grass(), deck], 64, [500, 350], [300, 350], {
      ...options,
      fromLevel: 1,
    });
    const up = service.route(board, [grass(), deck], 64, [300, 350], [500, 350], {
      ...options,
      toLevel: 1,
    });

    expect(down).not.toBeNull();
    expect(down?.segments[0]?.level).toBe(1);
    expect(down?.segments.some((segment) => segment.transition?.type === 'drop')).toBe(true);
    // Вверх 1.4 ипари не поднять: звена нет, настил недоступен.
    expect(up).toBeNull();
  });

  it('не спускает с настила выше dropIpari', () => {
    const deck = rect(2, 'support', 450, 300, 100, 100, { kind: 'bridge', speed: 150, elevation: 140, height: 16 }, 20);
    const down = service.route(board, [grass(), deck], 64, [500, 350], [300, 350], {
      ...options,
      fromLevel: 1,
    });

    expect(down).toBeNull();
  });

  it('даёт забраться на низкую мебель и не пускает на высокий шкаф', () => {
    const table = rect(2, 'obstacle', 400, 300, 100, 100, {
      kind: 'table',
      height: 51,
      blocksMovement: true,
      blocksVision: false,
    });
    const wardrobe = rect(3, 'obstacle', 600, 300, 100, 100, {
      kind: 'wardrobe',
      height: 128,
      blocksMovement: true,
      blocksVision: true,
    });
    const mesh = service.build(board, [grass(), table, wardrobe], 64, options);
    expect(mesh).not.toBeNull();
    const onTable = service.levelsAt(mesh!, [450, 350]);
    const onWardrobe = service.levelsAt(mesh!, [650, 350]);

    expect(onTable.some((level) => level.surface === 'furniture')).toBe(true);
    expect(onWardrobe.some((level) => level.surface === 'furniture')).toBe(false);
  });

  it('обходим диван по полу, а не срезаем по его верху', () => {
    const sofa = rect(2, 'obstacle', 450, 300, 200, 60, {
      kind: 'sofa',
      height: 62,
      blocksMovement: true,
      blocksVision: false,
    });
    const route = service.route(board, [grass(), sofa], 64, [400, 330], [700, 330], options);

    expect(route).not.toBeNull();
    expect(route!.segments.every((segment) => segment.level === 0)).toBe(true);
  });

  it('ходьба по дивану дороже ходьбы по полу', () => {
    const sofa = rect(2, 'obstacle', 450, 300, 200, 60, {
      kind: 'sofa',
      height: 62,
      blocksMovement: true,
      blocksVision: false,
    });
    const onSofa = service.route(board, [grass(), sofa], 64, [480, 330], [620, 330], options);
    const onGround = service.route(board, [grass()], 64, [480, 500], [620, 500], options);

    expect(onSofa).not.toBeNull();
    expect(onGround).not.toBeNull();
    expect(onSofa!.segments.some((segment) => segment.level > 0)).toBe(true);
    expect(onSofa!.cost).toBeGreaterThan(onGround!.cost * 2);
  });

  it('ковёр не меняет стоимость маршрута', () => {
    const rug = rect(2, 'obstacle', 400, 300, 200, 100, {
      kind: 'rug',
      height: 0,
      blocksMovement: false,
      blocksVision: false,
    });
    const plain = service.route(board, [grass()], 64, [300, 350], [700, 350], options);
    const withRug = service.route(board, [grass(), rug], 64, [300, 350], [700, 350], options);

    expect(plain).not.toBeNull();
    expect(withRug).not.toBeNull();
    expect(withRug!.cost).toBeCloseTo(plain!.cost, 6);
  });

  it('не сходит с лестницы или её перил через стену', () => {
    // Стена стоит вплотную к маршу: раньше маршрут поднимался на перила и
    // «спрыгивал» с них наружу, потому что уровни настила и перил не резались
    // стенами. Теперь обходить стену можно только вокруг торцов.
    const wall = element(
      2,
      'obstacle',
      {
        type: 'wall',
        width: 16,
        points: [
          [500, 100],
          [500, 700],
        ],
      },
      { blocksMovement: true, blocksVision: true, height: 128 },
    );
    const stairs = rect(3, 'support', 400, 200, 88, 400, {
      kind: 'stairs',
      elevation: 128,
      height: 16,
      speed: 100,
      railing: true,
      rotation: 0,
    });
    const route = service.route(board, [grass(), wall, stairs], 64, [450, 400], [600, 400], options);

    expect(route).not.toBeNull();
    expect(crossesRect(route?.points ?? [], 492, 120, 16, 560)).toBe(false);
  });

  it('не спрыгивает с торца настила через стену', () => {
    // Настил стоит у стены, которая выше его уровня: проба «снаружи» иначе
    // перескочила бы стену и нашла землю по другую сторону. Так с верхней
    // площадки лестницы открывался спуск сквозь стену дома.
    const wall = element(
      3,
      'obstacle',
      {
        type: 'wall',
        width: 16,
        points: [
          [360, 10],
          [360, 790],
        ],
      },
      { blocksMovement: true, blocksVision: true, height: 160 },
    );
    const deck = rect(2, 'support', 400, 300, 300, 100, { kind: 'bridge', speed: 150, elevation: 120, height: 16 }, 20);
    const through = service.route(board, [grass(), wall, deck], 64, [550, 350], [200, 350], {
      ...options,
      fromLevel: 1,
    });
    // Свободный торец по другую сторону — обычный спуск.
    const free = service.route(board, [grass(), wall, deck], 64, [550, 350], [820, 350], {
      ...options,
      fromLevel: 1,
    });

    expect(through).toBeNull();
    expect(free).not.toBeNull();
    expect(free?.segments.some((segment) => segment.transition?.type === 'drop')).toBe(true);
  });

  it('площадка перехода не режет стену', () => {
    // Площадка перехода — верхняя ступень марша, помеченная ромбом. Её вырез
    // с запасом радиуса тела иначе прорезал бы соседнюю стену и открыл проход.
    const wall = element(
      2,
      'obstacle',
      {
        type: 'wall',
        width: 16,
        points: [
          [300, 408],
          [700, 408],
        ],
      },
      { blocksMovement: true, blocksVision: true, height: 128 },
    );
    const landing = (targetBoardId: number | null): SceneElement => ({
      ...element(3, 'opening', { type: 'rect', x: 450, y: 380, w: 100, h: 56 }, { kind: 'stairs', state: 'open' }),
      targetBoardId,
    });

    const withLanding = service.route(board, [grass(), wall, landing(2)], 64, [500, 350], [500, 470], options);
    const plainStairs = service.route(board, [grass(), wall, landing(null)], 64, [500, 350], [500, 470], options);

    expect(withLanding).not.toBeNull();
    // Обход идёт вокруг торца стены, но сама стена под площадкой остаётся.
    expect(crossesRect(withLanding?.points ?? [], 430, 398, 140, 20)).toBe(false);
    // Открытый марш без пары — проход: он режет стену, и это видно по маршруту.
    expect(plainStairs).not.toBeNull();
    expect(crossesRect(plainStairs?.points ?? [], 430, 398, 140, 20)).toBe(true);
  });

  it('не оставляет пола под площадкой марша', () => {
    // Верхняя ступень марша — площадка перехода. Под ней шахта лестницы, а не
    // пол: иначе с кромки площадки можно спрыгнуть в закрытую клетку марша и
    // застрять там без выхода.
    const stairs = rect(2, 'support', 400, 200, 88, 400, {
      kind: 'stairs',
      elevation: 128,
      height: 16,
      speed: 100,
      railing: false,
      rotation: 0,
    });
    const landing = (targetBoardId: number | null, x: number): SceneElement => ({
      ...rect(3, 'opening', x, 520, 88, 80, { kind: 'stairs', state: 'open' }, 9),
      targetBoardId,
    });
    const underFlight = service.build(board, [grass(), stairs, landing(2, 400)], 64, options);
    const aside = service.build(board, [grass(), stairs, landing(2, 700)], 64, options);

    expect(underFlight).not.toBeNull();
    expect(service.levelsAt(underFlight!, [444, 560]).map((level) => level.level)).not.toContain(0);
    // Площадка в стороне от марша пол не режет: под ней обычный базовый слой.
    expect(aside).not.toBeNull();
    expect(service.levelsAt(aside!, [744, 560]).map((level) => level.level)).toContain(0);
  });

  it('не пропускает через открытое окно', () => {
    // Окно открывает вид, а не проход: створка не режет стену в навигации.
    const wall = element(
      2,
      'obstacle',
      {
        type: 'wall',
        width: 16,
        points: [
          [500, 100],
          [500, 700],
        ],
      },
      { blocksMovement: true, blocksVision: true, height: 128 },
    );
    const window = element(
      3,
      'opening',
      {
        type: 'wall',
        width: 16,
        points: [
          [500, 350],
          [500, 450],
        ],
      },
      { kind: 'window', state: 'open', blocksVision: false },
    );
    const route = service.route(board, [grass(), wall, window], 64, [400, 400], [600, 400], options);

    expect(route).not.toBeNull();
    expect(crossesRect(route?.points ?? [], 492, 120, 16, 560)).toBe(false);
  });

  it('клик в непроходимую зону ведёт к ближайшей кромке, а не в центроид', () => {
    const obstacle = rect(2, 'obstacle', 400, 300, 200, 200, { blocksMovement: true });
    const route = service.route(board, [grass(), obstacle], 64, [200, 400], [405, 400], options);

    expect(route).not.toBeNull();
    const end = route!.points[route!.points.length - 1];
    expect(end[0]).toBeCloseTo(400 - options.agentRadius - SCENE_NAVIGATION.obstacleMargin, 0);
    expect(end[1]).toBeCloseTo(400, 0);
  });

  it('сдвиг клика вдоль непроходимой зоны сдвигает конец маршрута', () => {
    const elements = [grass(), rect(2, 'obstacle', 400, 300, 200, 200, { blocksMovement: true })];
    const first = service.route(board, elements, 64, [200, 400], [405, 400], options);
    const shifted = service.route(board, elements, 64, [200, 400], [405, 450], options);

    expect(first).not.toBeNull();
    expect(shifted).not.toBeNull();
    const firstEnd = first!.points[first!.points.length - 1];
    const shiftedEnd = shifted!.points[shifted!.points.length - 1];
    expect(shiftedEnd[0]).toBeCloseTo(firstEnd[0], 0);
    expect(shiftedEnd[1] - firstEnd[1]).toBeCloseTo(50, 0);
  });

  it('проходит щель шириной 1 ипари телом 0.3 и не проходит 0.4', () => {
    // Шахматные стены: верхняя заканчивается на y=400, нижняя начинается там
    // же; единственный проход — щель между ними по x.
    const walls = (gap: number): SceneElement[] => [
      grass(),
      rect(2, 'obstacle', 400, 0, 64, 400, { blocksMovement: true }),
      rect(3, 'obstacle', 464 + gap, 400, 64, 400, { blocksMovement: true }),
    ];

    const wide = service.route(board, walls(64), 64, [300, 400], [700, 400]);
    const narrow = service.route(board, walls(25.6), 64, [300, 400], [700, 400]);

    expect(wide).not.toBeNull();
    expect(narrow).toBeNull();
  });
});
