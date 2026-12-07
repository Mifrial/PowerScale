import { computed, ref, toRaw } from 'vue';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapAreaDecor } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapAreaGroup } from '@/modules/Roleplay/Map/Dto/MapAreaGroup';
import type { MapAreaShape } from '@/modules/Roleplay/Map/Dto/MapAreaShape';
import type { MapConflict } from '@/modules/Roleplay/Map/Dto/MapConflict';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapLineDecor } from '@/modules/Roleplay/Map/Dto/MapLineDecor';
import type { MapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import type { MapLineEdit } from '@/modules/Roleplay/Map/Dto/MapLineEdit';
import type { MapLineHandle } from '@/modules/Roleplay/Map/Dto/MapLineHandle';
import type { MapLineSegment } from '@/modules/Roleplay/Map/Dto/MapLineSegment';
import type { MapMeta } from '@/modules/Roleplay/Map/Dto/MapMeta';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapNodeEdit } from '@/modules/Roleplay/Map/Dto/MapNodeEdit';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSaveResult } from '@/modules/Roleplay/Map/Dto/MapSaveResult';
import type { MapSnapshot } from '@/modules/Roleplay/Map/Dto/MapSnapshot';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import type { MapVariantEdit } from '@/modules/Roleplay/Map/Dto/MapVariantEdit';
import type { MapWarning } from '@/modules/Roleplay/Map/Dto/MapWarning';
import { zeroMapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import { zeroMapLineHandle } from '@/modules/Roleplay/Map/Dto/MapLineHandle';
import { MAP_FILL_OPACITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_FILL_OPACITY';
import { MAP_DECOR_LIMITS, MAP_DECOR_SETS, isMapDecorSet } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import { MAP_SEEDING_DEFAULTS, MAP_SEEDING_LIMITS } from '@/modules/Roleplay/Map/Constant/Map/MAP_SEEDING';
import { MAP_LINE_DEPTH } from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_DEPTH';
import { MAP_AREA_STROKE } from '@/modules/Roleplay/Map/Constant/Map/MAP_AREA_STROKE';
import {
  MAP_LINE_DEFAULT_COLOR_BLEND,
  MAP_LINE_FLOW_DEFAULTS,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_LINE_DECOR';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import { getMapApi } from '@/modules/Roleplay/Map/init';
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';
import { clampInt } from '@/modules/Roleplay/Map/Utils/clampInt';
import { clampToEditBounds } from '@/modules/Roleplay/Map/Utils/mapEditBounds';

const HISTORY_LIMIT = 50;
/** Предел объёма истории в байтах (UTF-16): большие карты не должны копить копии. */
const HISTORY_BYTES_LIMIT = 16 * 1024 * 1024;
/** Сколько шагов оставлять даже в огромной карте. */
const HISTORY_MIN_KEEP = 5;

/** Полный черновик карты: локальные правки, публикация, конфликт и история. */
export function useMapDraft() {
  const draft = ref<MapDetail | null>(null);
  const baseline = ref<MapDetail | null>(null);
  const baselineJson = ref('');
  const saving = ref(false);
  const error = ref<string | null>(null);
  const conflict = ref<MapConflict | null>(null);
  const warnings = ref<MapWarning[]>([]);
  const tempId = ref(0);
  const history = ref<string[]>([]);
  const future = ref<string[]>([]);
  /** Растёт при каждой правке черновика: холст перерисовывается без deep-watch. */
  const revision = ref(0);
  /** Флаг правок: сравнение JSON всего черновика на 6000 объектов стоило ~1 с. */
  const dirty = ref(false);
  let inTransaction = false;
  /** Транзакция начата, но снимок ещё не снят: клик без сдвига не платит за него. */
  let pendingHistory = false;
  /** Индекс областей по id: линейный поиск по 6000 объектам стоил до 23 мс. */
  let areaIndex: Map<number, MapArea> | null = null;
  let areaIndexSource: MapArea[] | null = null;

  const canEdit = computed(() => draft.value?.canEdit ?? false);
  const canUndo = computed(() => history.value.length > 0);
  const canRedo = computed(() => future.value.length > 0);

  function setBaseline(detail: MapDetail): void {
    const raw = toRaw(detail);
    const copy = structuredClone(raw);
    baseline.value = copy;
    draft.value = structuredClone(raw);
    if (!copy.groups) copy.groups = [];
    if (!draft.value.groups) draft.value.groups = [];
    if (!copy.symbols) copy.symbols = [];
    if (!draft.value.symbols) draft.value.symbols = [];
    for (const area of draft.value.areas) {
      area.shapes.forEach(normalizeAreaShape);
      if (area.groupId === undefined) area.groupId = null;
      normalizeAreaStroke(area);
    }
    for (const area of copy.areas) {
      if (area.groupId === undefined) area.groupId = null;
      normalizeAreaStroke(area);
    }
    baselineJson.value = serialize(copy);
    conflict.value = null;
    warnings.value = [];
    dirty.value = false;
    resetHistory();
    revision.value += 1;
  }

  function discard(): void {
    if (!baseline.value) return;
    draft.value = structuredClone(toRaw(baseline.value));
    conflict.value = null;
    error.value = null;
    dirty.value = false;
    resetHistory();
    revision.value += 1;
  }

  function nextTempId(): number {
    tempId.value -= 1;

    return tempId.value;
  }

  async function save(force = false): Promise<MapSaveResult | null> {
    const current = draft.value;
    const base = baseline.value;
    if (!current || !base) return null;
    saving.value = true;
    error.value = null;
    try {
      const result = await getMapApi().save({
        id: base.id,
        expectedVersion: base.version,
        force,
        map: snapshotOf(current),
      });
      accept(result);

      return result;
    } catch (caught) {
      if (caught instanceof MapApiError && caught.code === 'MAP_VERSION_CONFLICT') {
        conflict.value = conflictOf(caught.details);
      } else {
        error.value = messageOf(caught);
      }

      return null;
    } finally {
      saving.value = false;
    }
  }

  async function saveAsCopy(): Promise<MapSaveResult | null> {
    const current = draft.value;
    if (!current) return null;
    saving.value = true;
    error.value = null;
    try {
      const snapshot = snapshotOf(current);
      snapshot.name = `${current.name} (копия)`;
      snapshot.visibility = 'private';
      const result = await getMapApi().save({ map: snapshot });
      accept(result);

      return result;
    } catch (caught) {
      error.value = messageOf(caught);

      return null;
    } finally {
      saving.value = false;
    }
  }

  async function archive(): Promise<boolean> {
    const base = baseline.value;
    if (!base) return false;
    try {
      await getMapApi().archive(base.id);

      return true;
    } catch (caught) {
      error.value = messageOf(caught);

      return false;
    }
  }

  function clearWarnings(): void {
    warnings.value = [];
  }

  /** Убирает текст ошибки публикации, не трогая черновик. */
  function clearError(): void {
    error.value = null;
  }

  function beginHistory(): void {
    if (inTransaction) return;
    inTransaction = true;
    pendingHistory = true;
  }

  function endHistory(): void {
    // Пока идёт транзакция (перетаскивание, массовая правка), счётчик ревизии
    // не дёргается на каждое движение: холст перерисовывает только динамику,
    // а статичный слой собирается один раз в конце.
    const changed = inTransaction && !pendingHistory;
    inTransaction = false;
    pendingHistory = false;
    if (changed) revision.value += 1;
  }

  function cancelHistory(): void {
    if (!inTransaction) return;
    const changed = !pendingHistory;
    if (changed) history.value.pop();
    inTransaction = false;
    pendingHistory = false;
    if (changed) revision.value += 1;
  }

  function undo(): void {
    const snapshot = history.value.pop();
    if (snapshot === undefined || !draft.value) return;
    future.value.push(serialize(draft.value));
    draft.value = JSON.parse(snapshot) as MapDetail;
    inTransaction = false;
    pendingHistory = false;
    dirty.value = serialize(draft.value) !== baselineJson.value;
    revision.value += 1;
  }

  function redo(): void {
    const snapshot = future.value.pop();
    if (snapshot === undefined || !draft.value) return;
    history.value.push(serialize(draft.value));
    draft.value = JSON.parse(snapshot) as MapDetail;
    inTransaction = false;
    pendingHistory = false;
    dirty.value = serialize(draft.value) !== baselineJson.value;
    revision.value += 1;
  }

  function updateNode(nodeId: number, edit: MapNodeEdit): void {
    const node = findNode(nodeId);
    if (!node) return;
    record();
    node.name = edit.name;
    node.shortInfo = edit.shortInfo;
    node.publicInfo = edit.publicInfo;
    node.gmInfo = edit.gmInfo;
    if (node.linkedMapId !== edit.linkedMapId) node.linkedMap = edit.linkedMap ?? null;
    node.linkedMapId = edit.linkedMapId;
    node.icon = edit.icon;
  }

  function addNode(edit: MapNodeEdit, variantId: number, point: MapPoint): number {
    record();
    const node: MapNode = {
      id: nextTempId(),
      name: edit.name,
      shortInfo: edit.shortInfo,
      publicInfo: edit.publicInfo,
      gmInfo: edit.gmInfo,
      linkedMapId: edit.linkedMapId,
      linkedMap: edit.linkedMap ?? null,
      icon: edit.icon,
      placements: [{ variantId, x: point[0], y: point[1], isPresent: true, labelOverride: '' }],
    };
    draft.value?.nodes.push(node);

    return node.id;
  }

  function removeNode(nodeId: number): void {
    const current = draft.value;
    if (!current) return;
    record();
    current.nodes = current.nodes.filter((node) => node.id !== nodeId);
    // Поселение — один объект: вместе с местом уходит и его спрайт.
    current.symbols = current.symbols.filter((symbol) => symbol.nodeId !== nodeId);
    for (const area of current.areas) {
      if (area.nodeId === nodeId) area.nodeId = null;
    }
  }

  function moveNode(nodeId: number, variantId: number, point: MapPoint): void {
    const node = findNode(nodeId);
    if (!node) return;
    record();
    const placement = node.placements.find((candidate) => candidate.variantId === variantId);
    if (placement) {
      placement.x = point[0];
      placement.y = point[1];

      return;
    }

    node.placements.push({ variantId, x: point[0], y: point[1], isPresent: true, labelOverride: '' });
  }

  /**
   * Добавляет поселение одним объектом: узел и связанный с ним штамп.
   *
   * @param edit Поля узла.
   * @param symbolFields Поля спрайта без места и связи.
   * @param variantId Вариант, где стоит место.
   * @param point Мировая точка основания.
   *
   * @returns Id узла и штампа.
   */
  function addSettlement(
    edit: MapNodeEdit,
    symbolFields: Omit<MapSymbol, 'id' | 'sortOrder' | 'x' | 'y' | 'nodeId'>,
    variantId: number,
    point: MapPoint,
  ): { nodeId: number; symbolId: number } {
    beginHistory();
    try {
      const nodeId = addNode(edit, variantId, point);
      const symbolId = addSymbol({
        ...symbolFields,
        x: point[0],
        y: point[1],
        nodeId,
      });

      return { nodeId, symbolId };
    } finally {
      endHistory();
    }
  }

  /**
   * Меняет поселение одним шагом: поля узла и спрайт.
   *
   * @param nodeId Узел поселения.
   * @param edit Поля узла.
   * @param symbolFields Поля спрайта.
   */
  function updateSettlement(
    nodeId: number,
    edit: MapNodeEdit,
    symbolFields: Partial<
      Pick<
        MapSymbol,
        | 'assetId'
        | 'assetPublicId'
        | 'assetMeta'
        | 'scale'
        | 'rotation'
        | 'mirror'
        | 'footprint'
        | 'footprintHandles'
        | 'front'
        | 'frontHandles'
        | 'trampledFootprint'
        | 'trampledHandles'
        | 'shadowFootprint'
        | 'shadowHandles'
        | 'trampled'
      >
    >,
  ): void {
    beginHistory();
    try {
      updateNode(nodeId, edit);
      const symbol = draft.value?.symbols.find((candidate) => candidate.nodeId === nodeId);
      if (symbol !== undefined) {
        updateSymbol(symbol.id, symbolFields);
      }
    } finally {
      endHistory();
    }
  }

  /**
   * Переносит поселение: спрайт и размещение узла в текущем варианте.
   *
   * @param nodeId Узел поселения.
   * @param variantId Вариант.
   * @param point Новая точка основания.
   */
  function moveSettlement(nodeId: number, variantId: number, point: MapPoint): void {
    const symbol = draft.value?.symbols.find((candidate) => candidate.nodeId === nodeId);
    if (symbol === undefined) return;
    beginHistory();
    try {
      updateSymbol(symbol.id, { x: point[0], y: point[1] });
      moveNode(nodeId, variantId, point);
    } finally {
      endHistory();
    }
  }

  /**
   * Удаляет поселение целиком: узел и связанный штамп.
   *
   * @param nodeId Узел поселения.
   */
  function removeSettlement(nodeId: number): void {
    removeNode(nodeId);
  }

  function updateArea(areaId: number, edit: MapAreaEdit): void {
    const area = findArea(areaId);
    if (!area) return;
    record();
    Object.assign(area, areaFields(edit));
  }

  /** Добавляет пачку областей одним шагом истории. */
  function addAreas(
    items: { edit: MapAreaEdit; path: MapPoint[]; handles?: MapHandle[] }[],
    variantId: number,
  ): number[] {
    record();
    const current = draft.value;
    if (!current) return [];
    let sortOrder = nextSortOrder(current.areas);
    const ids: number[] = [];
    for (const item of items) {
      const area: MapArea = {
        id: nextTempId(),
        ...areaFields(item.edit),
        sortOrder,
        shapes:
          item.path.length >= 3
            ? [
                {
                  variantId,
                  path: copyPoints(item.path),
                  handles: copyHandles(item.path, item.handles),
                  isPresent: true,
                },
              ]
            : [],
      };
      sortOrder += 1;
      current.areas.push(area);
      ids.push(area.id);
    }
    areaIndex = null;

    return ids;
  }

  function addArea(edit: MapAreaEdit, variantId: number, path: MapPoint[]): number {
    record();
    const current = draft.value;
    if (!current) return 0;
    const area: MapArea = {
      id: nextTempId(),
      ...areaFields(edit),
      sortOrder: nextSortOrder(current.areas),
      shapes:
        path.length >= 3
          ? [
              {
                variantId,
                path: copyPoints(path),
                handles: path.map(() => zeroMapHandle()),
                isPresent: true,
              },
            ]
          : [],
    };
    current.areas.push(area);
    areaIndex = null;

    return area.id;
  }

  /** Поднимает или опускает область внутри её слоя. */
  function moveArea(areaId: number, direction: -1 | 1): void {
    const current = draft.value;
    const area = findArea(areaId);
    if (!current || !area) return;
    const group = current.areas
      .filter((candidate) => candidate.layer === area.layer)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
    const index = group.findIndex((candidate) => candidate.id === areaId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= group.length) return;
    record();
    [group[index], group[target]] = [group[target], group[index]];
    group.forEach((candidate, order) => {
      candidate.sortOrder = order;
    });
  }

  function removeArea(areaId: number): void {
    const current = draft.value;
    if (!current) return;
    record();
    current.areas = current.areas.filter((area) => area.id !== areaId);
    areaIndex = null;
  }

  /** Удаляет пачку областей одним шагом истории. */
  function removeAreas(areaIds: number[]): number {
    const current = draft.value;
    if (!current || areaIds.length === 0) return 0;
    const ids = new Set(areaIds);
    const before = current.areas.length;
    const remaining = current.areas.filter((area) => !ids.has(area.id));
    if (remaining.length === before) return 0;
    record();
    current.areas = remaining;
    areaIndex = null;

    return before - remaining.length;
  }

  /** Создаёт группу областей. */
  function addGroup(label: string): number {
    record();
    const current = draft.value;
    if (!current) return 0;
    const group: MapAreaGroup = { id: nextTempId(), label: label.trim() };
    current.groups.push(group);

    return group.id;
  }

  /** Меняет подпись группы. */
  function updateGroup(groupId: number, label: string): void {
    const group = draft.value?.groups.find((candidate) => candidate.id === groupId);
    if (!group) return;
    record();
    group.label = label.trim();
  }

  /** Удаляет группу; её члены остаются без группы. */
  function removeGroup(groupId: number): void {
    const current = draft.value;
    if (!current) return;
    record();
    current.groups = current.groups.filter((group) => group.id !== groupId);
    for (const area of current.areas) {
      if (area.groupId === groupId) area.groupId = null;
    }
  }

  /** Переводит область в группу или выводит из неё. */
  function setAreaGroup(areaId: number, groupId: number | null): void {
    const area = findArea(areaId);
    if (!area) return;
    record();
    area.groupId = groupId;
  }

  /**
   * Массово меняет поля выбранных областей.
   *
   * Декор — частичный: поля накладываются поверх текущего, поэтому правка
   * плотности заливки не стирает набор символов. null очищает декор.
   */
  function updateAreas(
    areaIds: number[],
    fields: Partial<Pick<MapArea, 'color' | 'stroke' | 'strokeWidth' | 'speed' | 'label' | 'groupId'>> & {
      decor?: Partial<MapAreaDecor> | null;
    },
  ): void {
    const current = draft.value;
    if (!current || areaIds.length === 0) return;
    record();
    const ids = new Set(areaIds);
    for (const area of current.areas) {
      if (!ids.has(area.id)) continue;
      if (fields.color !== undefined) area.color = fields.color;
      if (fields.stroke !== undefined) area.stroke = normalizeAreaStrokeColor(fields.stroke);
      if (fields.strokeWidth !== undefined) area.strokeWidth = clampStrokeWidth(fields.strokeWidth);
      if (fields.speed !== undefined) area.speed = clampSpeed(fields.speed);
      if (fields.label !== undefined) area.label = fields.label;
      if (fields.decor !== undefined) {
        area.decor = fields.decor === null ? {} : normalizeAreaDecor({ ...area.decor, ...fields.decor });
      }
      if (fields.groupId !== undefined) area.groupId = fields.groupId;
    }
  }

  function translateArea(areaId: number, variantId: number, delta: MapPoint): void {
    const shape = findAreaShape(areaId, variantId);
    if (!shape) return;
    record();
    shape.path = shape.path.map((point) => [point[0] + delta[0], point[1] + delta[1]] as MapPoint);
  }

  function setAreaPath(areaId: number, variantId: number, path: MapPoint[]): void {
    if (!findArea(areaId)) return;
    record();
    const shape = ensureAreaShape(areaId, variantId);
    if (!shape) return;
    shape.path = copyPoints(path);
    normalizeAreaShape(shape);
  }

  function setAreaVertex(areaId: number, variantId: number, index: number, point: MapPoint): void {
    const shape = findAreaShape(areaId, variantId);
    if (!shape || index < 0 || index >= shape.path.length) return;
    record();
    // Copy-on-write: кэш холста видит правку по новой ссылке на массив.
    shape.path = shape.path.map((current, position) =>
      position === index ? ([point[0], point[1]] as MapPoint) : current,
    );
  }

  function insertAreaVertex(
    areaId: number,
    variantId: number,
    index: number,
    point: MapPoint,
    handle: MapHandle = zeroMapHandle(),
  ): void {
    const shape = findAreaShape(areaId, variantId);
    if (!shape) return;
    record();
    normalizeAreaShape(shape);
    const position = Math.min(Math.max(0, index + 1), shape.path.length);
    const path = shape.path.slice();
    path.splice(position, 0, [point[0], point[1]]);
    shape.path = path;
    const handles = shape.handles.slice();
    handles.splice(position, 0, handle);
    shape.handles = handles;
  }

  function removeAreaVertex(areaId: number, variantId: number, index: number): void {
    const shape = findAreaShape(areaId, variantId);
    if (!shape || shape.path.length <= 3 || index < 0 || index >= shape.path.length) return;
    record();
    normalizeAreaShape(shape);
    shape.path = shape.path.filter((_, position) => position !== index);
    shape.handles = shape.handles.filter((_, position) => position !== index);
  }

  /** Ручка Безье вершины контура. */
  function setAreaHandle(areaId: number, variantId: number, index: number, side: 'in' | 'out', offset: MapPoint): void {
    const shape = findAreaShape(areaId, variantId);
    if (!shape || index < 0 || index >= shape.path.length) return;
    record();
    normalizeAreaShape(shape);
    shape.handles = shape.handles.map((handle, position) =>
      position === index ? { ...handle, [side]: [offset[0], offset[1]] } : handle,
    );
  }

  function updateLine(lineId: number, edit: MapLineEdit): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    line.color = edit.color;
    line.speed = clampSpeed(edit.speed);
    line.segments = segmentStyles(edit.segments, line.points.length, edit.color, line.speed);
    line.colorBlend = clampColorBlend(edit.colorBlend);
    line.decor = normalizeDecor(edit.decor);
    line.label = edit.label;
    if (edit.widthAll) {
      line.widths = line.points.map(() => clampWidth(edit.width));
    }
    normalizeLine(line);
  }

  function addLine(edit: MapLineEdit, variantId: number, points: MapPoint[]): number {
    record();
    const current = draft.value;
    if (!current) return 0;
    const width = clampWidth(edit.width);
    const line: MapLine = {
      id: nextTempId(),
      variantId,
      color: edit.color,
      speed: clampSpeed(edit.speed),
      points: copyPoints(points),
      widths: points.map(() => width),
      handles: autoHandles(points),
      segments: segmentStyles(edit.segments, points.length, edit.color, clampSpeed(edit.speed)),
      colorBlend: clampColorBlend(edit.colorBlend),
      decor: normalizeDecor(edit.decor),
      label: edit.label,
      isPresent: true,
      sortOrder: nextSortOrder(current.lines),
    };
    current.lines.push(line);

    return line.id;
  }

  /** Поднимает или опускает ленту в её варианте. */
  function moveLine(lineId: number, direction: -1 | 1): void {
    const current = draft.value;
    const line = findLine(lineId);
    if (!current || !line) return;
    const group = current.lines
      .filter((candidate) => candidate.variantId === line.variantId)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
    const index = group.findIndex((candidate) => candidate.id === lineId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= group.length) return;
    record();
    [group[index], group[target]] = [group[target], group[index]];
    group.forEach((candidate, order) => {
      candidate.sortOrder = order;
    });
  }

  /** Стиль одного сегмента ленты. */
  function setLineSegmentStyle(lineId: number, index: number, segment: MapLineSegment): void {
    const line = findLine(lineId);
    if (!line || index < 0 || index >= line.points.length - 1) return;
    record();
    normalizeLine(line);
    const base = segmentStyleOf(line);
    if (line.segments.length === 0) {
      line.segments = line.points.slice(1).map(() => ({ ...base }));
    }
    line.segments[index] = { speed: clampSpeed(segment.speed), color: segment.color };
  }

  /** Возвращает все сегменты ленты к цвету и скорости по умолчанию. */
  function resetLineSegments(lineId: number): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    line.segments = [];
  }

  function removeLine(lineId: number): void {
    const current = draft.value;
    if (!current) return;
    record();
    current.lines = current.lines.filter((line) => line.id !== lineId);
  }

  /** Ставит штамп: ассет, место и параметры. */
  function addSymbol(fields: Omit<MapSymbol, 'id' | 'sortOrder'>): number {
    record();
    const current = draft.value;
    if (!current) return 0;
    const symbol: MapSymbol = {
      ...fields,
      nodeId: fields.nodeId ?? null,
      id: nextTempId(),
      sortOrder: nextSortOrder(current.symbols),
    };
    current.symbols.push(symbol);

    return symbol.id;
  }

  /** Меняет место, спрайт или параметры штампа. */
  function updateSymbol(
    symbolId: number,
    fields: Partial<
      Pick<
        MapSymbol,
        | 'x'
        | 'y'
        | 'scale'
        | 'rotation'
        | 'mirror'
        | 'sortOrder'
        | 'footprint'
        | 'footprintHandles'
        | 'front'
        | 'frontHandles'
        | 'trampledFootprint'
        | 'trampledHandles'
        | 'shadowFootprint'
        | 'shadowHandles'
        | 'trampled'
        | 'assetId'
        | 'assetPublicId'
        | 'assetMeta'
        | 'nodeId'
      >
    >,
  ): void {
    const symbol = draft.value?.symbols.find((candidate) => candidate.id === symbolId);
    if (!symbol) return;
    record();
    Object.assign(symbol, fields);
  }

  function removeSymbol(symbolId: number): void {
    const current = draft.value;
    if (!current) return;
    const symbol = current.symbols.find((candidate) => candidate.id === symbolId);
    if (symbol === undefined) return;
    record();
    current.symbols = current.symbols.filter((candidate) => candidate.id !== symbolId);
    // У поселения удаление спрайта убирает и место: это один объект.
    if (symbol.nodeId !== null && symbol.nodeId !== undefined) {
      current.nodes = current.nodes.filter((node) => node.id !== symbol.nodeId);
    }
  }

  /** Удаляет пачку штампов одним шагом истории. */
  function removeSymbols(symbolIds: number[]): number {
    const current = draft.value;
    if (!current || symbolIds.length === 0) return 0;
    const ids = new Set(symbolIds);
    const before = current.symbols.length;
    const remaining = current.symbols.filter((symbol) => !ids.has(symbol.id));
    if (remaining.length === before) return 0;
    record();
    current.symbols = remaining;

    return before - remaining.length;
  }

  function translateLine(lineId: number, delta: MapPoint): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    line.points = line.points.map((point) => [point[0] + delta[0], point[1] + delta[1]] as MapPoint);
  }

  function setLinePoints(lineId: number, points: MapPoint[]): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    normalizeLine(line);
    line.points = copyPoints(points);
  }

  function setLineVertex(lineId: number, index: number, point: MapPoint): void {
    const line = findLine(lineId);
    if (!line || index < 0 || index >= line.points.length) return;
    record();
    line.points[index] = [point[0], point[1]];
  }

  function setLineHandle(lineId: number, index: number, side: 'in' | 'out', offset: MapPoint): void {
    const line = findLine(lineId);
    if (!line || index < 0 || index >= line.points.length) return;
    record();
    normalizeLine(line);
    line.handles[index][side] = [Math.round(offset[0]), Math.round(offset[1])];
  }

  function setLineWidth(lineId: number, index: number, width: number): void {
    const line = findLine(lineId);
    if (!line || index < 0 || index >= line.points.length) return;
    record();
    normalizeLine(line);
    line.widths[index] = Math.min(20000, Math.max(1, Math.round(width)));
  }

  /** Автоматические ручки Безье: плавная кривая по точкам, концы остаются прямыми. */
  function smoothLine(lineId: number): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    normalizeLine(line);
    line.handles = autoHandles(line.points);
  }

  /** Одна ширина на все точки ленты. */
  function setLineWidthAll(lineId: number, width: number): void {
    const line = findLine(lineId);
    if (!line || line.points.length === 0) return;
    record();
    normalizeLine(line);
    const value = clampWidth(width);
    line.widths = line.points.map(() => value);
  }

  /** Масштабирует все ширины ленты относительно перетаскиваемой точки. */
  function scaleLineWidths(lineId: number, index: number, width: number): void {
    const line = findLine(lineId);
    if (!line || index < 0 || index >= line.points.length) return;
    const base = line.widths[index] ?? 1;
    const target = clampWidth(width);
    if (base <= 0 || target === base) return;
    record();
    normalizeLine(line);
    const factor = target / base;
    line.widths = line.widths.map((value) => clampWidth(Math.round(value * factor)));
    line.widths[index] = target;
  }

  function insertLineVertex(
    lineId: number,
    index: number,
    point: MapPoint,
    width: number,
    handle: MapLineHandle,
  ): void {
    const line = findLine(lineId);
    if (!line) return;
    record();
    normalizeLine(line);
    const position = Math.min(Math.max(0, index + 1), line.points.length);
    if (line.segments.length > 0) {
      const source = Math.max(0, Math.min(position - 1, line.segments.length - 1));
      line.segments.splice(source, 0, { ...(line.segments[source] ?? segmentStyleOf(line)) });
    }
    line.points.splice(position, 0, [Math.round(point[0]), Math.round(point[1])]);
    line.widths.splice(position, 0, Math.max(1, Math.round(width)));
    line.handles.splice(position, 0, {
      in: [Math.round(handle.in[0]), Math.round(handle.in[1])],
      out: [Math.round(handle.out[0]), Math.round(handle.out[1])],
    });
  }

  function removeLineVertex(lineId: number, index: number): void {
    const line = findLine(lineId);
    if (!line || line.points.length <= 2 || index < 0 || index >= line.points.length) return;
    record();
    normalizeLine(line);
    if (line.segments.length > 0) {
      line.segments.splice(Math.min(index, line.segments.length - 1), 1);
    }
    line.points.splice(index, 1);
    line.widths.splice(index, 1);
    line.handles.splice(index, 1);
  }

  function updateVariant(variantId: number, edit: MapVariantEdit): void {
    const variant = findVariant(variantId);
    if (!variant) return;
    record();
    variant.label = edit.label;
    variant.fromMinutes = edit.fromMinutes === null ? null : Math.round(edit.fromMinutes);
    variant.sortOrder = Math.round(edit.sortOrder);
    variant.millimetersPerPixel = edit.millimetersPerPixel === null ? null : Math.round(edit.millimetersPerPixel);
    variant.isDefault = edit.isDefault;
    if (edit.isBaseFileTouched) {
      variant.baseFile =
        edit.filePublicId === null
          ? null
          : {
              publicId: edit.filePublicId,
              width: edit.fileWidth ?? null,
              height: edit.fileHeight ?? null,
            };
    }
    applyDefaults(variantId, edit.isDefault);
  }

  /** Дополняет размеры подложки после загрузки картинки, если сервер их не вернул. */
  function setVariantBaseSize(variantId: number, width: number, height: number): void {
    const variant = findVariant(variantId);
    if (!variant || !variant.baseFile) return;
    if (variant.baseFile.width === width && variant.baseFile.height === height) return;
    variant.baseFile.width = width;
    variant.baseFile.height = height;
    revision.value += 1;
  }

  function addVariant(edit: MapVariantEdit): number {
    record();
    const variant: MapVariant = {
      id: nextTempId(),
      label: edit.label,
      fromMinutes: edit.fromMinutes === null ? null : Math.round(edit.fromMinutes),
      sortOrder: Math.round(edit.sortOrder),
      baseFile:
        edit.filePublicId === null
          ? null
          : {
              publicId: edit.filePublicId,
              width: edit.fileWidth ?? null,
              height: edit.fileHeight ?? null,
            },
      millimetersPerPixel: edit.millimetersPerPixel === null ? null : Math.round(edit.millimetersPerPixel),
      isDefault: edit.isDefault,
    };
    draft.value?.variants.push(variant);
    applyDefaults(variant.id, edit.isDefault);

    return variant.id;
  }

  function removeVariant(variantId: number): void {
    const current = draft.value;
    if (!current || current.variants.length <= 1) return;
    record();
    const removed = current.variants.find((variant) => variant.id === variantId);
    current.variants = current.variants.filter((variant) => variant.id !== variantId);
    current.nodes = current.nodes.map((node) => ({
      ...node,
      placements: node.placements.filter((placement) => placement.variantId !== variantId),
    }));
    current.areas = current.areas.map((area) => ({
      ...area,
      shapes: area.shapes.filter((shape) => shape.variantId !== variantId),
    }));
    current.lines = current.lines.filter((line) => line.variantId !== variantId);
    if (removed?.isDefault && current.variants.length > 0) {
      current.variants[0].isDefault = true;
    }
  }

  function updateMeta(meta: MapMeta): void {
    const current = draft.value;
    if (!current) return;
    record();
    current.name = meta.name;
    current.description = meta.description;
    current.visibility = meta.visibility;
    current.fillOpacity = meta.fillOpacity;
  }

  function accept(result: MapSaveResult): void {
    const { warnings: saveWarnings, ...detail } = result;
    const copy = structuredClone(detail);
    baseline.value = copy;
    draft.value = structuredClone(detail);
    baselineJson.value = serialize(copy);
    warnings.value = saveWarnings;
    conflict.value = null;
    error.value = null;
    dirty.value = false;
    resetHistory();
    revision.value += 1;
  }

  function applyDefaults(variantId: number, isDefault: boolean): void {
    const variants = draft.value?.variants;
    if (!variants || variants.length === 0) return;
    if (isDefault) {
      for (const variant of variants) {
        variant.isDefault = variant.id === variantId;
      }

      return;
    }

    if (!variants.some((variant) => variant.isDefault)) {
      const first = variants.find((variant) => variant.id === variantId) ?? variants[0];
      first.isDefault = true;
    }
  }

  function record(): void {
    dirty.value = true;
    if (!inTransaction) {
      revision.value += 1;
      pushHistory();

      return;
    }
    // Внутри транзакции ревизия растёт только на выходе: иначе перетаскивание
    // на 6000 объектах пересобирает весь статичный слой на каждом кадре.
    if (pendingHistory) {
      pushHistory();
      pendingHistory = false;
    }
  }

  function pushHistory(): void {
    if (!draft.value) return;
    history.value.push(serialize(draft.value));
    if (history.value.length > HISTORY_LIMIT) history.value.shift();
    // Снимок на 1000+ областей весит мегабайты: держим историю ещё и по объёму,
    // иначе браузер съедает память на полусотне копий.
    let bytes = history.value.reduce((sum, entry) => sum + entry.length * 2, 0);
    while (
      history.value.length > HISTORY_MIN_KEEP &&
      (history.value.length > HISTORY_LIMIT || bytes > HISTORY_BYTES_LIMIT)
    ) {
      const removed = history.value.shift();
      bytes -= (removed?.length ?? 0) * 2;
    }
    future.value = [];
  }

  function resetHistory(): void {
    history.value = [];
    future.value = [];
    inTransaction = false;
    pendingHistory = false;
  }

  function normalizeLine(line: MapLine): void {
    while (line.widths.length < line.points.length) line.widths.push(1);
    while (line.handles.length < line.points.length) line.handles.push(zeroMapLineHandle());
    line.widths = line.widths.slice(0, line.points.length);
    line.handles = line.handles.slice(0, line.points.length);
    const segments = Math.max(0, line.points.length - 1);
    if (line.segments.length > 0) {
      while (line.segments.length < segments) {
        line.segments.push({ ...(line.segments.at(-1) ?? segmentStyleOf(line)) });
      }
      line.segments = line.segments.slice(0, segments);
    }
  }

  function normalizeAreaShape(shape: MapAreaShape): void {
    const handles = shape.handles ?? [];
    if (handles.length === shape.path.length) return;
    shape.handles = shape.path.map((_, index) => handles[index] ?? zeroMapHandle());
  }

  function findNode(nodeId: number): MapNode | undefined {
    return draft.value?.nodes.find((node) => node.id === nodeId);
  }

  function findArea(areaId: number): MapArea | undefined {
    const areas = draft.value?.areas;
    if (!areas) return undefined;
    if (areaIndex === null || areaIndexSource !== areas) {
      areaIndex = new Map();
      for (const area of areas) areaIndex.set(area.id, area);
      areaIndexSource = areas;
    }

    return areaIndex.get(areaId);
  }

  function findAreaShape(areaId: number, variantId: number) {
    return findArea(areaId)?.shapes.find((shape) => shape.variantId === variantId);
  }

  function ensureAreaShape(areaId: number, variantId: number) {
    const area = findArea(areaId);
    if (!area) return undefined;
    let shape = area.shapes.find((candidate) => candidate.variantId === variantId);
    if (!shape) {
      shape = { variantId, path: [], handles: [], isPresent: true };
      area.shapes.push(shape);
    }
    normalizeAreaShape(shape);

    return shape;
  }

  function findLine(lineId: number): MapLine | undefined {
    return draft.value?.lines.find((line) => line.id === lineId);
  }

  function findVariant(variantId: number): MapVariant | undefined {
    return draft.value?.variants.find((variant) => variant.id === variantId);
  }

  return {
    draft,
    baseline,
    revision,
    saving,
    error,
    conflict,
    warnings,
    dirty,
    canEdit,
    canUndo,
    canRedo,
    setBaseline,
    discard,
    save,
    saveAsCopy,
    archive,
    clearWarnings,
    clearError,
    beginHistory,
    endHistory,
    cancelHistory,
    undo,
    redo,
    nextTempId,
    updateNode,
    addNode,
    removeNode,
    moveNode,
    addSettlement,
    updateSettlement,
    moveSettlement,
    removeSettlement,
    updateArea,
    updateAreas,
    addArea,
    addAreas,
    removeArea,
    removeAreas,
    addGroup,
    updateGroup,
    removeGroup,
    setAreaGroup,
    moveArea,
    translateArea,
    setAreaPath,
    setAreaVertex,
    setAreaHandle,
    insertAreaVertex,
    removeAreaVertex,
    updateLine,
    addLine,
    removeLine,
    moveLine,
    setLineSegmentStyle,
    resetLineSegments,
    translateLine,
    setLinePoints,
    setLineVertex,
    setLineHandle,
    setLineWidth,
    setLineWidthAll,
    scaleLineWidths,
    smoothLine,
    insertLineVertex,
    removeLineVertex,
    addSymbol,
    updateSymbol,
    removeSymbol,
    removeSymbols,
    updateVariant,
    addVariant,
    removeVariant,
    setVariantBaseSize,
    updateMeta,
  };
}

function snapshotOf(detail: MapDetail): MapSnapshot {
  const raw = toRaw(detail);
  const bounds = variantBounds(detail);

  return {
    name: detail.name,
    description: detail.description,
    visibility: detail.visibility,
    kind: detail.kind ?? 'art',
    fillOpacity: detail.fillOpacity,
    variants: detail.variants.map((variant) => ({
      id: variant.id,
      label: variant.label,
      fromMinutes: variant.fromMinutes,
      sortOrder: variant.sortOrder,
      filePublicId: variant.baseFile?.publicId ?? null,
      millimetersPerPixel: variant.millimetersPerPixel,
      isDefault: variant.isDefault,
    })),
    nodes: raw.nodes.map((node) => ({
      ...node,
      placements: node.placements.map((placement) => {
        const point = clampPoint([placement.x, placement.y], boundsFor(bounds, placement.variantId));

        return { ...placement, x: point[0], y: point[1] };
      }),
    })),
    groups: raw.groups.map((group) => ({ ...group })),
    areas: raw.areas.map((area) => ({
      ...area,
      decor: normalizeAreaDecor(area.decor),
      shapes: area.shapes.map((shape) => {
        const path = clampPointsExtended(shape.path, boundsFor(bounds, shape.variantId));
        const handles = (shape.handles ?? []).map((handle) => ({
          in: roundPoint(handle.in),
          out: roundPoint(handle.out),
        }));
        while (handles.length < path.length) handles.push({ in: [0, 0], out: [0, 0] });

        return { ...shape, path, handles: handles.slice(0, path.length) };
      }),
    })),
    lines: raw.lines.map((line) => lineForSave(line, boundsFor(bounds, line.variantId))),
    symbols: (raw.symbols ?? []).map((symbol) => symbolForSave(symbol)),
  };
}

/** Штамп в снимке: только то, что знает сервер. */
function symbolForSave(symbol: MapSymbol): MapSymbol {
  return {
    id: symbol.id,
    assetId: symbol.assetId,
    assetPublicId: symbol.assetPublicId,
    assetMeta: symbol.assetMeta,
    x: Math.round(symbol.x),
    y: Math.round(symbol.y),
    scale: symbol.scale,
    rotation: symbol.rotation,
    mirror: symbol.mirror,
    sortOrder: symbol.sortOrder,
    footprint: symbol.footprint ?? null,
    footprintHandles: symbol.footprintHandles ?? null,
    front: symbol.front ?? null,
    frontHandles: symbol.frontHandles ?? null,
    trampledFootprint: symbol.trampledFootprint ?? null,
    trampledHandles: symbol.trampledHandles ?? null,
    shadowFootprint: symbol.shadowFootprint ?? null,
    shadowHandles: symbol.shadowHandles ?? null,
    trampled: symbol.trampled === true,
    nodeId: symbol.nodeId ?? null,
  };
}

interface WorldBounds {
  width: number;
  height: number;
}

function variantBounds(detail: MapDetail): Map<number, WorldBounds> {
  const bounds = new Map<number, WorldBounds>();
  for (const variant of detail.variants) {
    bounds.set(variant.id, {
      width: positiveSize(variant.baseFile?.width, MAP_CANVAS_CONFIG.fallbackWidth),
      height: positiveSize(variant.baseFile?.height, MAP_CANVAS_CONFIG.fallbackHeight),
    });
  }

  return bounds;
}

function boundsFor(bounds: Map<number, WorldBounds>, variantId: number): WorldBounds {
  return (
    bounds.get(variantId) ?? {
      width: MAP_CANVAS_CONFIG.fallbackWidth,
      height: MAP_CANVAS_CONFIG.fallbackHeight,
    }
  );
}

function positiveSize(value: number | null | undefined, fallback: number): number {
  return typeof value === 'number' && value > 0 ? value : fallback;
}

function lineForSave(line: MapLine, bounds: WorldBounds): MapLine {
  const points = clampPointsExtended(line.points, bounds);
  const widths = (line.widths ?? []).map((width) => Math.min(20000, Math.max(1, Math.round(width))));
  const handles = (line.handles ?? []).map((handle) => ({
    in: roundPoint(handle.in),
    out: roundPoint(handle.out),
  }));
  while (widths.length < points.length) widths.push(widths[widths.length - 1] ?? 1);
  while (handles.length < points.length) handles.push({ in: [0, 0], out: [0, 0] });

  return {
    ...line,
    points,
    widths: widths.slice(0, points.length),
    handles: handles.slice(0, points.length),
    segments: segmentStyles(line.segments, points.length, line.color, line.speed),
    colorBlend: clampColorBlend(line.colorBlend),
    decor: normalizeDecor(line.decor),
  };
}

function clampPoint(point: MapPoint, bounds: WorldBounds): MapPoint {
  return [clampCoordinate(point[0], bounds.width), clampCoordinate(point[1], bounds.height)];
}

function clampCoordinate(value: number, max: number): number {
  if (!Number.isFinite(value)) return 0;

  return Math.min(max, Math.max(0, Math.round(value)));
}

/** Области и ленты сохраняются вместе с запасом за краем мира. */
function clampPointsExtended(points: MapPoint[], bounds: WorldBounds): MapPoint[] {
  return points.map((point) => clampToEditBounds(point, bounds));
}

function roundPoint(point: MapPoint): MapPoint {
  return [Math.round(point[0]), Math.round(point[1])];
}

function copyPoints(points: MapPoint[]): MapPoint[] {
  return points.map((point) => [point[0], point[1]] as MapPoint);
}

/** JSON-снимок без обхода реактивного прокси: на 6000 объектах ~33 мс вместо ~450. */
function serialize(detail: MapDetail): string {
  return JSON.stringify(toRaw(detail));
}

/** Ручки под размер контура; недостающие и лишние отбрасываются. */
function copyHandles(points: MapPoint[], handles?: MapHandle[]): MapHandle[] {
  return points.map((_, index) => {
    const handle = handles?.[index];
    if (!handle) return zeroMapHandle();

    return {
      in: [handle.in[0], handle.in[1]],
      out: [handle.out[0], handle.out[1]],
    };
  });
}

/** Плавные ручки по соседним точкам; концы не изгибаются. */
function autoHandles(points: MapPoint[]): MapLineHandle[] {
  if (points.length < 3) {
    return points.map(() => zeroMapLineHandle());
  }
  const last = points.length - 1;

  return points.map((point, index) => {
    if (index === 0 || index === last) {
      return zeroMapLineHandle();
    }

    const previous = points[index - 1];
    const next = points[index + 1];
    const tangentX = next[0] - previous[0];
    const tangentY = next[1] - previous[1];
    const length = Math.hypot(tangentX, tangentY);
    if (length === 0) {
      return zeroMapLineHandle();
    }

    const unitX = tangentX / length;
    const unitY = tangentY / length;
    const before = Math.hypot(point[0] - previous[0], point[1] - previous[1]) / 3;
    const after = Math.hypot(next[0] - point[0], next[1] - point[1]) / 3;

    return {
      in: [-Math.round(unitX * before), -Math.round(unitY * before)],
      out: [Math.round(unitX * after), Math.round(unitY * after)],
    };
  });
}

function areaFields(edit: MapAreaEdit): Omit<MapArea, 'id' | 'shapes'> {
  return {
    layer: edit.layer,
    color: edit.color,
    stroke: normalizeAreaStrokeColor(edit.stroke),
    strokeWidth: clampStrokeWidth(edit.strokeWidth),
    decor: normalizeAreaDecor(edit.decor),
    speed: clampSpeed(edit.speed),
    label: edit.label,
    nodeId: edit.nodeId,
    groupId: edit.groupId,
    sortOrder: edit.sortOrder,
  };
}

/** Пустая строка или `#rrggbb`: иное — границы нет. */
function normalizeAreaStrokeColor(value: string | null | undefined): string {
  if (typeof value !== 'string') return '';

  const color = value.trim();

  return /^#[0-9a-fA-F]{6}$/.test(color) ? color.toLowerCase() : '';
}

/** Толщина границы в допустимом диапазоне. */
function clampStrokeWidth(value: number | undefined): number {
  return clampInt(
    value ?? MAP_AREA_STROKE.defaultWidth,
    MAP_AREA_STROKE.minWidth,
    MAP_AREA_STROKE.maxWidth,
    MAP_AREA_STROKE.defaultWidth,
  );
}

/** Дополняет прочитанную область полями границы: старые строки без них. */
function normalizeAreaStroke(area: MapArea): void {
  area.stroke = normalizeAreaStrokeColor(area.stroke);
  area.strokeWidth = clampStrokeWidth(area.strokeWidth);
}

/** Базовый стиль ленты для новых сегментов. */
function segmentStyleOf(line: MapLine): MapLineSegment {
  return { speed: line.speed, color: line.color };
}

/** Стили сегментов: пусто или ровно по числу сегментов. */
function segmentStyles(
  styles: MapLineSegment[] | undefined,
  points: number,
  color: string,
  speed: number,
): MapLineSegment[] {
  const expected = Math.max(0, points - 1);
  const source = styles ?? [];
  if (source.length === 0) return [];

  return Array.from({ length: expected }, (_, index) => {
    const style = source[index] ?? source.at(-1);

    return style ? { speed: clampSpeed(style.speed), color: style.color ?? color } : { speed, color };
  });
}

function clampSpeed(value: number): number {
  if (!Number.isFinite(value)) return 5000;

  return Math.min(10000, Math.max(0, Math.round(value)));
}

function clampWidth(value: number): number {
  if (!Number.isFinite(value)) return 1;

  return Math.min(20000, Math.max(1, Math.round(value)));
}

function clampColorBlend(value: number | undefined): number {
  if (value === undefined || !Number.isFinite(value)) return MAP_LINE_DEFAULT_COLOR_BLEND;

  return Math.min(1000, Math.max(0, Math.round(value)));
}

function clampRange(value: number, min: number, max: number, fallback: number): number {
  if (!Number.isFinite(value)) return fallback;

  return Math.min(max, Math.max(min, Math.round(value)));
}

function normalizeDecor(decor: MapLineDecor | null | undefined): MapLineDecor {
  const result: MapLineDecor = {};
  if (decor?.water !== undefined) result.water = decor.water === true;
  if (decor?.road === 'dirt' || decor?.road === 'paved') result.road = decor.road;
  if (decor?.fillOpacity !== undefined) {
    result.fillOpacity = clampRange(decor.fillOpacity, 0, 100, MAP_FILL_OPACITY.default);
  }
  if (decor?.depth !== undefined && decor.depth > 0) {
    result.depth = clampRange(decor.depth, 0, 100, 0);
    if (decor.depthWidth !== undefined) {
      result.depthWidth = clampRange(
        decor.depthWidth,
        MAP_LINE_DEPTH.minWidthPercent,
        MAP_LINE_DEPTH.max,
        MAP_LINE_DEPTH.defaultWidth,
      );
    }
  }

  const flow = decor?.flow;
  if (!flow?.enabled) return result;
  result.flow = {
    enabled: true,
    speed: clampRange(flow.speed, 1, 600, MAP_LINE_FLOW_DEFAULTS.speed),
    density: clampRange(flow.density, 0, 100, MAP_LINE_FLOW_DEFAULTS.density),
    opacity: clampRange(flow.opacity, 0, 100, MAP_LINE_FLOW_DEFAULTS.opacity),
    color: /^#[0-9a-fA-F]{6}$/.test(flow.color) ? flow.color : MAP_LINE_FLOW_DEFAULTS.color,
    direction: flow.direction === -1 ? -1 : 1,
    seed: clampRange(flow.seed, 0, 1000000, MAP_LINE_FLOW_DEFAULTS.seed),
  };

  return result;
}

function normalizeAreaDecor(decor: MapAreaDecor | null | undefined): MapAreaDecor {
  const result: MapAreaDecor = {};
  if (decor?.fillOpacity !== undefined) {
    result.fillOpacity = clampRange(decor.fillOpacity, 0, 100, MAP_FILL_OPACITY.default);
  }

  if (decor?.set !== undefined && isMapDecorSet(decor.set)) {
    const info = MAP_DECOR_SETS[decor.set];
    result.set = decor.set;
    result.density = clampRange(
      decor.density ?? info.density,
      MAP_DECOR_LIMITS.density.min,
      MAP_DECOR_LIMITS.density.max,
      info.density,
    );
    result.scale = clampRange(
      decor.scale ?? info.scale,
      MAP_DECOR_LIMITS.scale.min,
      MAP_DECOR_LIMITS.scale.max,
      info.scale,
    );
    result.jitter = clampRange(
      decor.jitter ?? info.jitter,
      MAP_DECOR_LIMITS.jitter.min,
      MAP_DECOR_LIMITS.jitter.max,
      info.jitter,
    );
    result.seed = clampRange(decor.seed ?? 0, MAP_DECOR_LIMITS.seed.min, MAP_DECOR_LIMITS.seed.max, 0);
  }

  const seeding = decor?.seeding;
  if (seeding !== undefined) {
    const sprites = (seeding.sprites ?? [])
      .filter((sprite) => typeof sprite.code === 'string' && sprite.code !== '' && Number(sprite.share) > 0)
      .slice(0, MAP_SEEDING_LIMITS.sprites.max)
      .map((sprite) => ({
        code: sprite.code,
        share: clampRange(sprite.share, 0, 100, 1),
      }));
    if (sprites.length > 0) {
      const scaleMin = clampRange(
        seeding.scaleMin,
        MAP_SEEDING_LIMITS.scale.min,
        MAP_SEEDING_LIMITS.scale.max,
        MAP_SEEDING_DEFAULTS.scaleMin,
      );
      result.seeding = {
        sprites,
        density: clampRange(
          seeding.density,
          MAP_SEEDING_LIMITS.density.min,
          MAP_SEEDING_LIMITS.density.max,
          MAP_SEEDING_DEFAULTS.density,
        ),
        scaleMin,
        scaleMax: Math.max(
          scaleMin,
          clampRange(
            seeding.scaleMax,
            MAP_SEEDING_LIMITS.scale.min,
            MAP_SEEDING_LIMITS.scale.max,
            MAP_SEEDING_DEFAULTS.scaleMax,
          ),
        ),
        clump: clampRange(
          seeding.clump,
          MAP_SEEDING_LIMITS.clump.min,
          MAP_SEEDING_LIMITS.clump.max,
          MAP_SEEDING_DEFAULTS.clump,
        ),
        jitter: clampRange(
          seeding.jitter,
          MAP_SEEDING_LIMITS.jitter.min,
          MAP_SEEDING_LIMITS.jitter.max,
          MAP_SEEDING_DEFAULTS.jitter,
        ),
        seed: clampRange(
          seeding.seed,
          MAP_SEEDING_LIMITS.seed.min,
          MAP_SEEDING_LIMITS.seed.max,
          MAP_SEEDING_DEFAULTS.seed,
        ),
        shadow: seeding.shadow === 'all' || seeding.shadow === 'none' ? seeding.shadow : MAP_SEEDING_DEFAULTS.shadow,
        avoidLines: typeof seeding.avoidLines === 'boolean' ? seeding.avoidLines : MAP_SEEDING_DEFAULTS.avoidLines,
      };
    }
  }

  return result;
}

function nextSortOrder(items: { sortOrder: number }[]): number {
  if (items.length === 0) return 0;

  return Math.max(...items.map((item) => item.sortOrder)) + 1;
}

function conflictOf(details: unknown): MapConflict | null {
  if (typeof details !== 'object' || details === null) return null;
  const record = details as Record<string, unknown>;
  if (typeof record.currentVersion !== 'number') return null;

  return {
    currentVersion: record.currentVersion,
    updatedAt: typeof record.updatedAt === 'number' ? record.updatedAt : 0,
    updatedBy: typeof record.updatedBy === 'number' ? record.updatedBy : null,
  };
}

function messageOf(caught: unknown): string {
  if (caught instanceof MapApiError) return caught.message;
  if (caught instanceof Error) return caught.message;

  return 'Не удалось сохранить карту';
}

/** Публичный API черновика для редактора. */
export type MapDraftApi = ReturnType<typeof useMapDraft>;
