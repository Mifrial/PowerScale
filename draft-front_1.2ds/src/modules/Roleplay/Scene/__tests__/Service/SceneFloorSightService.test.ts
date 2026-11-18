import { describe, expect, it } from 'vitest';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneElementKind } from '@/modules/Roleplay/Scene/Enum/SceneElementKind';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import {
  SceneFloorSightService,
  type SceneFloorSightPoint,
} from '@/modules/Roleplay/Scene/Service/SceneFloorSightService';

const RESOLUTION = 64;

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

function element(
  id: number,
  boardId: number,
  kind: SceneElementKind,
  shape: SceneShape,
  props: SceneElementProps = {},
  targetBoardId: number | null = null,
): SceneElement {
  return {
    id,
    boardId,
    kind,
    shape,
    props,
    sortOrder: id,
    targetBoardId,
    asset: null,
  };
}

const enclosure = (parentBoardId: number, childBoardId: number): SceneEnclosure => ({
  id: childBoardId,
  parentBoardId,
  childBoardId,
  footprint: { type: 'rect', x: 700, y: 700, w: 400, h: 400 },
  elevation: 128,
  label: null,
  sortOrder: 0,
});

const root = board(1, 2000, 2000);
const upper = board(2, 400, 400);

const elements: SceneElement[] = [
  // Двор: общая земля корня.
  element(10, 1, 'terrain', { type: 'rect', x: 0, y: 0, w: 2000, h: 2000 }, { kind: 'grass' }),
  // Плита верхнего этажа с колодцем.
  element(20, 2, 'terrain', { type: 'rect', x: 0, y: 0, w: 400, h: 400 }, { kind: 'dirt' }),
  element(21, 2, 'opening', { type: 'rect', x: 160, y: 160, w: 80, h: 80 }, { kind: 'stairs' }),
  // Наружная стена верхнего этажа с окном на западной половине.
  element(22, 2, 'obstacle', {
    type: 'wall',
    width: 16,
    points: [
      [0, 100],
      [400, 100],
    ],
  }),
  element(
    23,
    2,
    'opening',
    {
      type: 'wall',
      width: 16,
      points: [
        [100, 100],
        [180, 100],
      ],
    },
    { kind: 'window' },
  ),
];

const model: SceneRenderModel = {
  activeBoardId: 2,
  resolution: RESOLUTION,
  boards: [root, upper],
  elements,
  enclosures: [enclosure(1, 2)],
  selection: [],
  mode: 'preview',
};

describe('SceneFloorSightService', () => {
  const service = new SceneFloorSightService();
  const scene = service.scene(model);

  it('видит актора нижнего этажа через колодец', () => {
    // Наблюдатель стоит у колодца, цель — под ним на первом этаже.
    expect(service.sees(scene, { boardId: 2, point: [200, 140] }, { boardId: 1, point: [900, 900] })).toBe(true);
  });

  it('не видит актора под плитой вне колодца', () => {
    // Луч пересекает плоскость плиты южнее колодца: пол закрывает вид.
    expect(service.sees(scene, { boardId: 2, point: [200, 140] }, { boardId: 1, point: [900, 1090] })).toBe(false);
  });

  it('в разрезе показывает нижний этаж планом', () => {
    expect(
      service.sees(scene, { boardId: 2, point: [200, 140] }, { boardId: 1, point: [900, 1090] }, { slabs: false }),
    ).toBe(true);
  });

  it('видит двор через окно и не видит через глухую стену', () => {
    // Окно западнее: луч из комнаты во двор проходит через проём.
    expect(service.sees(scene, { boardId: 2, point: [120, 200] }, { boardId: 1, point: [840, 100] })).toBe(true);

    // Та же геометрия, но луч упирается в глухую часть стены.
    expect(service.sees(scene, { boardId: 2, point: [300, 200] }, { boardId: 1, point: [1000, 100] })).toBe(false);
  });

  it('видит воду нижнего этажа сквозь окно, а не только сушу', () => {
    // Вода лежит ниже пола: её поверхность — не плита. Пол над прудом не
    // должен перекрывать луч, иначе вода с другого этажа всегда в тумане.
    const waterModel: SceneRenderModel = {
      ...model,
      elements: [
        ...elements,
        element(30, 1, 'terrain', { type: 'rect', x: 700, y: 300, w: 400, h: 400 }, { kind: 'water', depth: 96 }),
      ],
    };
    const waterScene = service.scene(waterModel);

    expect(
      service.seesSurface(waterScene, { boardId: 2, point: [120, 200] }, { boardId: 1, point: [850, 500], height: 96 }),
    ).toBe(true);
    // Берег севернее пруда виден так же: вырез не открывает лишнего.
    expect(
      service.seesSurface(waterScene, { boardId: 2, point: [120, 200] }, { boardId: 1, point: [850, 250], height: 96 }),
    ).toBe(true);
    // За глухой частью той же стены — по-прежнему скрыто.
    expect(
      service.seesSurface(
        waterScene,
        { boardId: 2, point: [120, 200] },
        { boardId: 1, point: [1200, 500], height: 96 },
      ),
    ).toBe(false);
  });

  it('стены нижнего этажа перекрывают луч, ушедший вниз', () => {
    // Луч с верхнего этажа к воде опускается ниже пола своего этажа и проходит
    // под его стеной. Стена нижнего этажа на том же месте обязана его
    // остановить: раньше она отбрасывалась как «ниже наблюдателя», и свет
    // уходил полосой за дом.
    const base: SceneElement[] = [
      element(10, 1, 'terrain', { type: 'rect', x: 0, y: 0, w: 2000, h: 2000 }, { kind: 'grass' }),
      element(20, 2, 'terrain', { type: 'rect', x: 0, y: 0, w: 400, h: 400 }, { kind: 'dirt' }),
      element(30, 1, 'terrain', { type: 'rect', x: 700, y: 600, w: 400, h: 200 }, { kind: 'water', depth: 96 }),
    ];
    const wall = element(
      40,
      1,
      'obstacle',
      {
        type: 'wall',
        width: 16,
        points: [
          [700, 800],
          [1100, 800],
        ],
      },
      { height: 128 },
    );
    const sceneWith = service.scene({ ...model, elements: [...base, wall] });
    const sceneWithout = service.scene({ ...model, elements: base });
    const from: SceneFloorSightPoint = { boardId: 2, point: [200, 200], height: 96 };
    const to: SceneFloorSightPoint = { boardId: 1, point: [900, 700], height: 96, surface: -96 };

    expect(service.seesSurface(sceneWith, from, to, { slabs: false })).toBe(false);
    expect(service.seesSurface(sceneWithout, from, to, { slabs: false })).toBe(true);
  });

  it('видит клетку двора через окно, но не под плитой', () => {
    expect(
      service.seesSurface(scene, { boardId: 2, point: [120, 200] }, { boardId: 1, point: [840, 100], height: 96 }),
    ).toBe(true);
    expect(
      service.seesSurface(scene, { boardId: 2, point: [200, 140] }, { boardId: 1, point: [900, 1090], height: 96 }),
    ).toBe(false);
  });

  it('видит актора сверху только через колодец', () => {
    expect(service.sees(scene, { boardId: 1, point: [900, 900] }, { boardId: 2, point: [200, 200] })).toBe(true);
    expect(service.sees(scene, { boardId: 1, point: [1000, 1000] }, { boardId: 2, point: [300, 300] })).toBe(false);
  });

  it('видит сквозь площадку перехода, как сквозь колодец', () => {
    const landingModel: SceneRenderModel = {
      ...model,
      elements: elements.map((item) => (item.id === 21 ? { ...item, targetBoardId: 1 } : item)),
    };
    const landingScene = service.scene(landingModel);

    // Площадка — верхняя ступень марша: в плите под ней вырез, поэтому луч
    // проходит так же, как через колодец без целевого поля.
    expect(service.sees(landingScene, { boardId: 2, point: [200, 140] }, { boardId: 1, point: [900, 900] })).toBe(true);
  });

  it('стены верхнего этажа ограничивают луч с марша', () => {
    // Наблюдатель стоит на верхней ступени (уровень пола этажа): глаз ниже
    // верхнего этажа, но выше стен своего. Луч идёт через колодец и упирается
    // в стену верхнего этажа, а не проходит сквозь неё.
    const from: SceneFloorSightPoint = { boardId: 1, point: [900, 900], surface: 128 };

    expect(service.sees(scene, from, { boardId: 2, point: [220, 20] })).toBe(false);
    // В окно той же стены тот же луч проходит.
    expect(service.sees(scene, from, { boardId: 2, point: [140, 20] })).toBe(true);
  });

  it('на одном поле не считает: там обзор по сетке', () => {
    expect(service.sees(scene, { boardId: 2, point: [100, 100] }, { boardId: 2, point: [300, 300] })).toBe(true);
  });

  it('запрос по запечённым растрам повторяет лучевую видимость', () => {
    const from: SceneFloorSightPoint = { boardId: 2, point: [300, 200] };
    const query = service.query(scene, from);
    const targets: ScenePoint[] = [
      [1000, 100],
      [100, 100],
      [200, 260],
      [600, 900],
      [900, 1090],
      [400, 1000],
    ];
    const target = query.prepare(1, 0, 0, 96);
    expect(target).not.toBeNull();
    for (const point of targets) {
      expect(query.sees(target!, point[0], point[1], 0, 96)).toBe(
        service.seesSurface(scene, from, { boardId: 1, point, height: 96 }),
      );
    }

    const windowed: SceneFloorSightPoint = { boardId: 2, point: [120, 200] };
    const windowQuery = service.query(scene, windowed);
    const windowTarget = windowQuery.prepare(1, 0, 0, 96);
    for (const point of targets) {
      expect(windowQuery.sees(windowTarget!, point[0], point[1], 0, 96)).toBe(
        service.seesSurface(scene, windowed, { boardId: 1, point, height: 96 }),
      );
    }
  });

  it('с крыши запрос не смотрит на стены своего этажа', () => {
    const from: SceneFloorSightPoint = { boardId: 2, point: [300, 200], surface: 128 };
    const query = service.query(scene, from, { onRoof: true });
    const target = query.prepare(1, 0, 0, 96)!;

    expect(query.sees(target, 1000, 100, 0, 96)).toBe(true);
  });

  it('с крыши пол этажа закрывает нижнюю дверь и окно', () => {
    // Проём нижнего этажа не должен светить на траву у стены. Причин две:
    // окно открыто только между подоконником и перемычкой, а пол этажа под
    // крышей не пускает луч вниз — иначе луч с крыши ныряет сквозь настил,
    // проходит нижнюю дверь на всю высоту и выходит наружу светлой полосой.
    const windowed: SceneRenderModel = {
      ...model,
      elements: [
        ...elements,
        element(
          50,
          1,
          'obstacle',
          {
            type: 'wall',
            width: 16,
            points: [
              [700, 1000],
              [1300, 1000],
            ],
          },
          { height: 128 },
        ),
        element(
          51,
          1,
          'opening',
          {
            type: 'wall',
            width: 16,
            points: [
              [900, 1000],
              [980, 1000],
            ],
          },
          { kind: 'window' },
        ),
      ],
    };
    const windowedScene = service.scene(windowed);
    const doored: SceneRenderModel = {
      ...windowed,
      elements: windowed.elements.map((item) =>
        item.id === 51 ? { ...item, props: { kind: 'door', sill: 0, lintel: 0, state: 'open' } } : item,
      ),
    };
    const dooredScene = service.scene(doored);
    const from: SceneFloorSightPoint = { boardId: 2, point: [300, 200], surface: 128 };
    // Цель сразу за стеной: луч пересекает плоскость пола под крышей внутри
    // пятна, а стену — на 120 (выше перемычки окна 86, ниже верха стены).
    const to: SceneFloorSightPoint = { boardId: 1, point: [940, 1015], height: 96 };

    // С крыши плита проверяется: ни окно, ни дверь наружу не светят.
    expect(service.seesSurface(windowedScene, from, to, { onRoof: true })).toBe(false);
    expect(service.seesSurface(dooredScene, from, to, { onRoof: true })).toBe(false);

    // Запечённый растр стен и плит знает то же самое.
    for (const sceneUnderTest of [windowedScene, dooredScene]) {
      const query = service.query(sceneUnderTest, from, { onRoof: true });
      const target = query.prepare(1, 0, 0, 96)!;
      expect(query.sees(target, 940, 1015, 0, 96)).toBe(false);
    }

    // Без проверки плиты луч уходит вниз: окно держит полоса, а дверь открыта
    // на всю высоту — это и были засветы у стены с крыши.
    expect(service.seesSurface(windowedScene, from, to, { slabs: false, onRoof: true })).toBe(false);
    expect(service.seesSurface(dooredScene, from, to, { slabs: false, onRoof: true })).toBe(true);
  });

  it('с крыши видно двор поверх стен своего этажа', () => {
    // Наблюдатель стоит на крыше над вторым этажом: стены этажа ниже него.
    const from: SceneFloorSightPoint = { boardId: 2, point: [300, 200], surface: 128 };
    const to: SceneFloorSightPoint = { boardId: 1, point: [1000, 100] };

    // Без признака крыши луч упирается в глухую стену второго этажа.
    expect(service.sees(scene, from, to)).toBe(false);
    expect(service.sees(scene, from, to, { onRoof: true })).toBe(true);
  });

  it('с крыши видно актора нижнего этажа', () => {
    const from: SceneFloorSightPoint = { boardId: 2, point: [200, 140], surface: 128 };

    expect(service.sees(scene, from, { boardId: 1, point: [900, 900] }, { onRoof: true })).toBe(true);
  });

  it('со второго этажа видно поверх низкой стены', () => {
    const lowWall: SceneRenderModel = {
      ...model,
      elements: model.elements.map((item) =>
        item.id === 22 ? { ...item, props: { ...item.props, height: 48 } } : item,
      ),
    };
    const lowScene = service.scene(lowWall);
    const from: SceneFloorSightPoint = { boardId: 2, point: [300, 200] };
    const to: SceneFloorSightPoint = { boardId: 1, point: [1000, 100] };

    // Без высоты стена закрывает взгляд: старые сцены не меняются.
    expect(service.sees(scene, from, to)).toBe(false);
    // Низкая стена ниже луча: двор виден поверх неё.
    expect(service.sees(lowScene, from, to)).toBe(true);

    // Запечённый растр стен знает ту же высоту.
    const lowQuery = service.query(lowScene, from);
    const lowTarget = lowQuery.prepare(1, 0, 0, 96);
    expect(lowTarget).not.toBeNull();
    expect(lowQuery.sees(lowTarget!, 1000, 100, 0, 96)).toBe(true);

    const query = service.query(scene, from);
    const target = query.prepare(1, 0, 0, 96);
    expect(query.sees(target!, 1000, 100, 0, 96)).toBe(false);
  });

  it('срезает стены нижнего этажа только под пятном плиты', () => {
    const walled: SceneRenderModel = {
      ...model,
      elements: [
        ...elements,
        element(30, 1, 'obstacle', {
          type: 'wall',
          width: 16,
          points: [
            [0, 950],
            [2000, 950],
          ],
        }),
      ],
    };
    const walledScene = service.scene(walled);
    // Наблюдатель — на нижнем этаже под разрезом, цель — выше стены.
    const from: SceneFloorSightPoint = { boardId: 1, point: [900, 1000] };
    const to: SceneFloorSightPoint = { boardId: 2, point: [200, 200] };

    // Без разреза луч упирается в стену этажа наблюдателя.
    expect(service.sees(walledScene, from, to, { slabs: false })).toBe(false);
    // Под пятном плиты стена срезана и в рисунке, и для взгляда.
    expect(
      service.sees(walledScene, from, to, {
        slabs: false,
        cut: { boardId: 1, bounds: { x: 700, y: 700, width: 400, height: 400 } },
      }),
    ).toBe(true);
  });
});
