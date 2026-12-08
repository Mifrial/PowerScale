import { computed, ref, toRaw, type Ref } from 'vue';
import type { CanvasPoint } from '@/modules/Roleplay/Map/Dto/CanvasPoint';
import type { MapAreaHitCandidate } from '@/modules/Roleplay/Map/Dto/MapAreaHitCandidate';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapNodeHitCandidate } from '@/modules/Roleplay/Map/Dto/MapNodeHitCandidate';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSize } from '@/modules/Roleplay/Map/Dto/MapSize';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import type { MapViewport } from '@/modules/Roleplay/Map/Dto/MapViewport';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import {
  mapGeometryService,
  mapHitTestService,
  mapSymbolPainter,
  mapViewportService,
} from '@/modules/Roleplay/Map/init';

/**
 * Просмотр карты: панорама, зум и выбор места.
 *
 * Не тянет черновик и редактор: в игре карту нельзя править, а клик только
 * открывает карточку места. Ленты и поверхности — материал редактора, поэтому
 * попадание по ним в место не превращается.
 */
export function useMapViewer(params: {
  map: Ref<MapDetail | null>;
  variant: Ref<MapVariant | null>;
  selected: Ref<MapHit | null>;
}) {
  const viewport = ref<MapViewport>({ scale: 1, offsetX: 0, offsetY: 0 });
  const canvasSize = ref<MapSize>({
    width: MAP_CANVAS_CONFIG.fallbackWidth,
    height: MAP_CANVAS_CONFIG.fallbackHeight,
  });
  const panning = ref(false);
  let pointerLast: CanvasPoint | null = null;
  let pointerStart: CanvasPoint | null = null;
  let moved = false;
  /** Первый размер холста: до него вид ещё не привязан к реальному кадру. */
  let sized = false;

  const worldSize = computed<MapSize>(() => ({
    width: params.variant.value?.baseFile?.width ?? MAP_CANVAS_CONFIG.fallbackWidth,
    height: params.variant.value?.baseFile?.height ?? MAP_CANVAS_CONFIG.fallbackHeight,
  }));

  const cursor = computed(() => (panning.value ? 'grabbing' : 'grab'));

  /** Точки мест текущего варианта. */
  const placements = computed<Record<number, MapPoint>>(() => {
    const detail = params.map.value;
    const variant = params.variant.value;
    if (!detail || !variant) return {};

    return mapGeometryService.placementPoints(detail.nodes, variant.id);
  });

  /** У места есть что показать в просмотре, кроме имени. */
  function nodeHasInfo(node: MapDetail['nodes'][number]): boolean {
    return node.shortInfo.trim() !== '' || (node.publicInfo ?? '').trim() !== '' || node.linkedMap !== null;
  }

  /** Штампы связанных поселений: только места с описанием. */
  const placeSymbols = computed<MapSymbol[]>(() => {
    const detail = params.map.value;
    if (!detail) return [];
    const withInfo = new Set(detail.nodes.filter(nodeHasInfo).map((node) => node.id));

    return detail.symbols.filter(
      (symbol) => symbol.nodeId !== null && symbol.nodeId !== undefined && withInfo.has(symbol.nodeId),
    );
  });

  const nodes = computed<MapNodeHitCandidate[]>(() =>
    Object.entries(placements.value)
      .filter(([nodeId]) => {
        const node = params.map.value?.nodes.find((candidate) => candidate.id === Number(nodeId));

        return node !== undefined && nodeHasInfo(node);
      })
      .map(([nodeId, point]) => ({
        id: Number(nodeId),
        x: point[0],
        y: point[1],
      })),
  );

  /** Площадные места: область с привязанным узлом и описанием. */
  const areas = computed<MapAreaHitCandidate[]>(() => {
    const detail = params.map.value;
    const variant = params.variant.value;
    if (!detail || !variant) return [];
    const withInfo = new Set(detail.nodes.filter(nodeHasInfo).map((node) => node.id));
    const candidates: MapAreaHitCandidate[] = [];
    for (const area of detail.areas) {
      if (area.nodeId === null || !withInfo.has(area.nodeId)) continue;
      const shape = area.shapes.find((item) => item.variantId === variant.id && item.isPresent);
      if (!shape) continue;
      candidates.push({ id: area.id, shape: toRaw(shape), sortOrder: area.sortOrder });
    }
    candidates.sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id);

    return candidates;
  });

  /** Узлы, у которых есть площадное место: точка не должна перебивать пятно. */
  const areaNodeIds = computed(
    () => new Set((params.map.value?.areas ?? []).flatMap((area) => (area.nodeId === null ? [] : [area.nodeId]))),
  );

  function fitToView(): void {
    viewport.value = mapViewportService.cover(canvasSize.value, worldSize.value);
  }

  /**
   * Держит вид в кадре и не даёт зуму уйти ниже заполнения.
   *
   * Просмотр не показывает фон за картой: масштаб не меньше `cover`, а края
   * карты не заходят внутрь кадра.
   */
  function clampView(next: MapViewport): MapViewport {
    const minScale = mapViewportService.coverScale(canvasSize.value, worldSize.value);
    const scaled =
      next.scale < minScale
        ? mapViewportService.zoomAt(
            next,
            { x: canvasSize.value.width / 2, y: canvasSize.value.height / 2 },
            minScale / next.scale,
          )
        : next;

    return mapViewportService.constrain(scaled, canvasSize.value, worldSize.value, 0, 0);
  }

  function resize(size: MapSize): void {
    canvasSize.value = size;
    if (!sized) {
      sized = true;
      fitToView();

      return;
    }
    viewport.value = clampView(viewport.value);
  }

  function zoomBy(factor: number): void {
    viewport.value = clampView(
      mapViewportService.zoomAt(
        viewport.value,
        {
          x: canvasSize.value.width / 2,
          y: canvasSize.value.height / 2,
        },
        factor,
      ),
    );
  }

  function zoomAt(screen: CanvasPoint, deltaY: number): void {
    viewport.value = clampView(mapViewportService.zoomAt(viewport.value, screen, deltaY < 0 ? 1.15 : 1 / 1.15));
  }

  function onPointerDown(point: MapPoint, screen: CanvasPoint): void {
    pointerStart = screen;
    pointerLast = screen;
    moved = false;
    panning.value = true;
  }

  function onPointerMove(point: MapPoint, screen: CanvasPoint): void {
    if (pointerStart !== null) {
      moved =
        moved || Math.hypot(screen.x - pointerStart.x, screen.y - pointerStart.y) > MAP_CANVAS_CONFIG.dragThreshold;
    }
    if (panning.value && pointerLast !== null) {
      viewport.value = clampView(
        mapViewportService.pan(viewport.value, screen.x - pointerLast.x, screen.y - pointerLast.y),
      );
    }
    pointerLast = screen;
  }

  function onPointerUp(point: MapPoint): void {
    const wasMoved = moved;
    pointerStart = null;
    pointerLast = null;
    panning.value = false;
    if (wasMoved) return;
    params.selected.value = selectPlaceAt(point);
  }

  /** Место под точкой: штамп-поселение, площадное место, затем точка. */
  function selectPlaceAt(point: MapPoint): MapHit | null {
    const symbol = mapSymbolPainter.hitTest(placeSymbols.value, point);
    if (symbol !== null && symbol.nodeId !== null && symbol.nodeId !== undefined) {
      return { kind: 'node', id: symbol.nodeId };
    }

    const areaHit = mapHitTestService.findArea(point, areas.value);
    if (areaHit?.kind === 'area') {
      const area = params.map.value?.areas.find((candidate) => candidate.id === areaHit.id);
      const nodeId = area?.nodeId;
      if (nodeId !== null && nodeId !== undefined) return { kind: 'node', id: nodeId };
    }

    const tolerance = MAP_CANVAS_CONFIG.nodeHitRadius / (viewport.value.scale || 1);
    const points = nodes.value.filter((node) => !areaNodeIds.value.has(node.id));
    const node = mapHitTestService.findNode(point, points, tolerance);
    if (node !== null) return node;

    return null;
  }

  return {
    viewport,
    canvasSize,
    cursor,
    fitToView,
    resize,
    zoomBy,
    zoomAt,
    onPointerDown,
    onPointerMove,
    onPointerUp,
  };
}
