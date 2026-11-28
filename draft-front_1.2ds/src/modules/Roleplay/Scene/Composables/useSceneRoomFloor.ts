import { computed } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import type { SceneBuilding } from '@/modules/Roleplay/Scene/Dto/SceneBuilding';
import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneDraftBoard } from '@/modules/Roleplay/Scene/Dto/SceneDraftBoard';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRoom } from '@/modules/Roleplay/Scene/Dto/SceneRoom';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';
import type { SceneDecorZone } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
import { sceneWallGraphService } from '@/modules/Roleplay/Scene/Service/Instance/sceneWallGraphService';

/** Зависимости комнат, строений и пола. */
interface SceneRoomFloorOptions {
  document: SceneEditorDocument;
  state: ReturnType<typeof useSceneDraft>;
  draft: Ref<SceneDraft>;
  selection: Ref<number[]>;
  selectedElement: ComputedRef<SceneDraftElement | null>;
  activeBoard: ComputedRef<SceneDraftBoard | null>;
  outlineTarget: Ref<SceneDecorZone | null>;
  openPanels: Ref<string[]>;
  createPreset: (definition: SceneToolDefinition) => SceneElementProps | undefined;
}

/**
 * Комнаты и строения поля, выбор грани и пол комнаты.
 *
 * Запросы идут по стенам и террейну черновика; действия меняют выделение и
 * панели, но не трогают инструменты карты.
 */
export function useSceneRoomFloor(options: SceneRoomFloorOptions) {
  const rooms = computed<SceneRoom[]>(() => {
    const board = options.activeBoard.value;
    if (board === null) {
      return [];
    }

    return sceneWallGraphService.rooms(options.draft.value.elements, board.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
  });
  const buildings = computed<SceneBuilding[]>(() => {
    const board = options.activeBoard.value;
    if (board === null) {
      return [];
    }

    return sceneWallGraphService.buildings(options.draft.value.elements, board.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
  });
  const selectedRoom = computed<SceneRoom | null>(() => {
    if (options.selection.value.length < 2) {
      return null;
    }

    return matchBySelection(rooms.value, options.selection.value);
  });
  const selectedBuilding = computed<SceneBuilding | null>(() => {
    if (options.selection.value.length < 2) {
      return null;
    }

    return matchBySelection(buildings.value, options.selection.value);
  });
  const selectedRoomFloor = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return null;
    }

    // Свой пол комнаты — тот, что по площади ближе всего к грани. Пол соседней
    // комнаты или дома внутри двора заметно меньше или больше и не подходит.
    let best: SceneDraftElement | null = null;
    let bestDiff = Infinity;
    for (const elementId of room.floorIds) {
      const element = options.draft.value.elements.find((item) => item.id === elementId);
      if (element === undefined) {
        continue;
      }

      const diff = Math.abs(shapeArea(element.shape) - room.area);
      if (diff < bestDiff && diff <= room.area * 0.15) {
        best = element;
        bestDiff = diff;
      }
    }

    return best;
  });
  const roomFloorKind = computed({
    get: () => selectedRoomFloor.value?.props.kind ?? 'dirt',
    set: (kind: string) => setRoomFloor(kind),
  });
  const roomAreaText = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return '';
    }

    return `${(room.area / (options.draft.value.resolution * options.draft.value.resolution)).toFixed(1)} ипари²`;
  });
  const selectionTitle = computed(() => {
    if (selectedRoom.value !== null) {
      return `Комната · ${roomAreaText.value}`;
    }

    if (selectedBuilding.value !== null) {
      return `Строение · ${options.selection.value.length} элементов`;
    }

    return 'Элементы';
  });
  const roomOverWater = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return false;
    }

    let x = 0;
    let y = 0;
    for (const point of room.points) {
      x += point[0];
      y += point[1];
    }

    const centroid: ScenePoint = [x / room.points.length, y / room.points.length];

    return options.draft.value.elements.some(
      (element) =>
        element.kind === 'terrain' &&
        element.props.overWater === true &&
        sceneGeometryService.contains(element.shape, centroid, 0),
    );
  });
  /** Грань, которой соответствует выделенный пол: комната или строение. */
  const floorOwner = computed<{ kind: 'room' | 'building'; elementIds: number[] } | null>(() => {
    const element = options.selectedElement.value;
    const board = options.activeBoard.value;
    if (element === null || element.kind !== 'terrain' || board === null) {
      return null;
    }

    const ids = sceneWallGraphService.buildingOfTerrain(options.draft.value.elements, board.id, element.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
    if (ids.length <= 1) {
      return null;
    }

    const wanted = new Set(ids);
    const matches = (candidate: { elementIds: number[] }): boolean =>
      candidate.elementIds.length === wanted.size && candidate.elementIds.every((id) => wanted.has(id));

    if (rooms.value.some(matches)) {
      return { kind: 'room', elementIds: ids };
    }

    if (buildings.value.some(matches)) {
      return { kind: 'building', elementIds: ids };
    }

    return null;
  });

  /** Кнопка «Всё строение» у выбранной стены. */
  function selectBuilding(): void {
    if (options.selectedElement.value === null) return;
    onBuilding(options.selectedElement.value.id);
  }

  /** Клик областью выбора: комната или строение под точкой. */
  function onPick(scope: 'room' | 'building', point: ScenePoint): void {
    const board = options.activeBoard.value;
    if (board === null) {
      return;
    }

    let ids: number[];
    if (scope === 'room') {
      let best: SceneRoom | null = null;
      for (const room of rooms.value) {
        if (!sceneGeometryService.pointInPolygon(point, room.points)) {
          continue;
        }

        if (best === null || room.area < best.area) {
          best = room;
        }
      }

      ids = best?.elementIds ?? [];
    } else {
      ids = sceneWallGraphService.buildingAt(options.draft.value.elements, board.id, point, {
        x: 0,
        y: 0,
        width: board.boundWidth,
        height: board.boundHeight,
      });
    }

    options.outlineTarget.value = null;
    options.state.select(ids);
    if (ids.length > 1) {
      options.openPanels.value = ['multi'];
    } else if (ids.length === 1) {
      options.openPanels.value = ['element'];
    }
  }

  /** Выбрать грань, которой принадлежит выделенный пол. */
  function selectFloorOwner(): void {
    const owner = floorOwner.value;
    if (owner === null) {
      return;
    }

    options.outlineTarget.value = null;
    options.state.select(owner.elementIds);
    options.openPanels.value = ['multi'];
  }

  /** Строение: связная сеть стен и всё внутри внешнего контура. */
  function onBuilding(wallId: number): void {
    const board = options.activeBoard.value;
    if (board === null) {
      return;
    }

    const ids = sceneWallGraphService.building(options.draft.value.elements, board.id, wallId, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
    if (ids.length === 0) {
      return;
    }

    options.outlineTarget.value = null;
    options.state.select(ids);
    options.openPanels.value = ids.length > 1 ? ['multi'] : ['element'];
  }

  /** Ставит пол комнаты: у существующего меняет тип, иначе создаёт полигон. */
  function setRoomFloor(kind: string): void {
    const room = selectedRoom.value;
    if (room === null) {
      return;
    }

    const floor = selectedRoomFloor.value;
    if (floor !== null) {
      options.state.updateElementProps(floor.id, { ...floor.props, kind });

      return;
    }

    const definition = options.document.tools.find((item) => item.id === 'terrain-polygon');
    if (definition === undefined) {
      return;
    }

    const id = options.state.createElement(
      definition,
      { type: 'polygon', points: room.points },
      { ...(options.createPreset(definition) ?? {}), kind, overWater: roomOverWater.value },
    );
    if (id === null) {
      return;
    }

    // Новый пол ложится под уже существующие полы внутри грани, иначе поверх
    // базы. Так пол двора не перекрывает пол дома, стоящего во дворе.
    const existing = options.draft.value.elements.filter((element) => room.floorIds.includes(element.id));
    if (existing.length > 0) {
      options.state.setSortOrder(id, Math.max(0, Math.min(...existing.map((element) => element.sortOrder)) - 1));
    }

    options.state.select([...room.elementIds, id]);
  }

  /** Подгоняет пол комнаты под текущий контур стен. */
  function fitRoomFloor(): void {
    const room = selectedRoom.value;
    if (room === null) {
      return;
    }

    const floor = selectedRoomFloor.value;
    if (floor === null) {
      setRoomFloor(roomFloorKind.value);

      return;
    }

    options.state.updateElementShape(floor.id, { type: 'polygon', points: room.points });
  }

  return {
    rooms,
    buildings,
    selectedRoom,
    selectedBuilding,
    selectedRoomFloor,
    roomFloorKind,
    roomAreaText,
    selectionTitle,
    roomOverWater,
    floorOwner,
    selectBuilding,
    onPick,
    selectFloorOwner,
    onBuilding,
    setRoomFloor,
    fitRoomFloor,
  };
}

function matchBySelection<T extends { elementIds: number[] }>(candidates: T[], selection: number[]): T | null {
  const wanted = new Set(selection);
  for (const candidate of candidates) {
    if (candidate.elementIds.length === wanted.size && candidate.elementIds.every((id) => wanted.has(id))) {
      return candidate;
    }
  }

  return null;
}

/** Площадь фигуры в единицах сцены²: для пола достаточно rect/circle/polygon. */
function shapeArea(shape: SceneShape): number {
  if (shape.type === 'rect') {
    return shape.w * shape.h;
  }

  if (shape.type === 'circle') {
    return Math.PI * shape.r * shape.r;
  }

  if (shape.type !== 'polygon') {
    return 0;
  }

  let area = 0;
  for (let index = 0; index < shape.points.length; index += 1) {
    const current = shape.points[index];
    const next = shape.points[(index + 1) % shape.points.length];
    area += current[0] * next[1] - next[0] * current[1];
  }

  return Math.abs(area) / 2;
}
