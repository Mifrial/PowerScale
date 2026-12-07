import type { MapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';

/** Пустые ручки: ребро без изгиба. */
export function zeroHandle(): MapHandle {
  return { in: [0, 0], out: [0, 0] };
}

/**
 * Контур из меты ассета.
 *
 * Данные потребителя приходят из JSON: проверяем форму, а не доверяем ей.
 */
export function metaContour(value: unknown): MapPoint[] | null {
  if (!Array.isArray(value) || value.length < 3) return null;
  const points: MapPoint[] = [];
  for (const entry of value as unknown[]) {
    if (!Array.isArray(entry) || entry.length < 2) return null;
    const [rawX, rawY] = entry as unknown[];
    const x = Number(rawX);
    const y = Number(rawY);
    if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
    points.push([x, y]);
  }

  return points;
}

/** Ручки из меты ассета: по одной на вершину, недостающие — нулевые. */
export function metaHandles(value: unknown, count: number): MapHandle[] | null {
  if (count <= 0) return null;
  if (!Array.isArray(value)) return Array.from({ length: count }, zeroHandle);
  const handles: MapHandle[] = [];
  for (let index = 0; index < count; index += 1) {
    const entry = value[index] as unknown;
    if (!entry || typeof entry !== 'object') {
      handles.push(zeroHandle());

      continue;
    }
    const handle = entry as Record<string, unknown>;
    handles.push({
      in: handleOffset(handle.in),
      out: handleOffset(handle.out),
    });
  }

  return handles;
}

/** Смещение ручки из меты: пара конечных чисел или ноль. */
function handleOffset(value: unknown): MapPoint {
  if (!Array.isArray(value) || value.length < 2) return [0, 0];
  const x = Number(value[0]);
  const y = Number(value[1]);
  if (!Number.isFinite(x) || !Number.isFinite(y)) return [0, 0];

  return [x, y];
}

/**
 * Контуры-шаблоны ассета: новый штамп наследует их при постановке.
 *
 * Ручки нормализуются по числу вершин: шаблон мог быть записан до их появления.
 */
export function symbolDefaults(
  meta: MapSymbolMeta | null | undefined,
): Pick<
  MapSymbol,
  | 'footprint'
  | 'footprintHandles'
  | 'front'
  | 'frontHandles'
  | 'trampledFootprint'
  | 'trampledHandles'
  | 'shadowFootprint'
  | 'shadowHandles'
  | 'trampled'
> {
  const source = meta ?? {};
  const footprint = metaContour(source.footprint);
  const front = metaContour(source.front);
  const trampledFootprint = metaContour(source.trampledFootprint);
  const shadowFootprint = metaContour(source.shadowFootprint);

  return {
    footprint,
    footprintHandles: metaHandles(source.footprintHandles, footprint?.length ?? 0),
    front,
    frontHandles: metaHandles(source.frontHandles, front?.length ?? 0),
    trampledFootprint,
    trampledHandles: metaHandles(source.trampledHandles, trampledFootprint?.length ?? 0),
    shadowFootprint,
    shadowHandles: metaHandles(source.shadowHandles, shadowFootprint?.length ?? 0),
    trampled: source.trampled === true,
  };
}
