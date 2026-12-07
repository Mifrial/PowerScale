import { ref } from 'vue';
import { describe, expect, it } from 'vitest';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import { useMapViewer } from '@/modules/Roleplay/Map/Composables/useMapViewer';

function variant(): MapVariant {
  return {
    id: 1,
    label: 'Основная',
    fromMinutes: null,
    sortOrder: 0,
    baseFile: null,
    millimetersPerPixel: 1000,
    isDefault: true,
  };
}

function settlement(): MapSymbol {
  return {
    id: 5,
    assetId: 50,
    assetPublicId: null,
    assetMeta: { code: 'settlement.city-01', kind: 'settlement', size: 100 },
    x: 100,
    y: 100,
    scale: 100,
    rotation: 0,
    mirror: 'none',
    sortOrder: 0,
    nodeId: 7,
  };
}

function detail(): MapDetail {
  return {
    id: 1,
    ownerId: 1,
    name: 'Аустан',
    description: '',
    visibility: 'private',
    folderCode: '',
    fillOpacity: 55,
    isArchived: false,
    version: 1,
    updatedBy: 1,
    createdAt: 0,
    updatedAt: 0,
    canEdit: false,
    variants: [variant()],
    nodes: [
      {
        id: 7,
        name: 'Аустан',
        shortInfo: 'Город у реки',
        linkedMapId: null,
        linkedMap: null,
        icon: '',
        placements: [{ variantId: 1, x: 100, y: 100, isPresent: true, labelOverride: '' }],
      },
    ],
    areas: [],
    groups: [],
    lines: [],
    symbols: [settlement()],
  };
}

describe('useMapViewer', () => {
  it('выбирает поселение по крупному штампу, а не только по точке узла', () => {
    const map = ref<MapDetail | null>(detail());
    const activeVariant = ref<MapVariant | null>(variant());
    const selected = ref<MapHit | null>(null);
    const viewer = useMapViewer({ map, variant: activeVariant, selected });

    // Точка выше основания на 40 px: в точке узла промах, но силуэт штампа накрывает.
    viewer.onPointerDown([100, 60], { x: 100, y: 60 });
    viewer.onPointerUp([100, 60]);

    expect(selected.value).toEqual({ kind: 'node', id: 7 });
  });

  it('не даёт увести край карты внутрь кадра', () => {
    const map = ref<MapDetail | null>(detail());
    const activeVariant = ref<MapVariant | null>(variant());
    const selected = ref<MapHit | null>(null);
    const viewer = useMapViewer({ map, variant: activeVariant, selected });

    viewer.resize({ width: 400, height: 300 });
    viewer.onPointerDown([0, 0], { x: 0, y: 0 });
    viewer.onPointerMove([0, 0], { x: 400, y: 400 });
    viewer.onPointerUp([0, 0]);

    // Мир 1200×900 при масштабе вписывания: левый/верхний край не сдвигается
    // вправо/вниз за пределы кадра.
    expect(viewer.viewport.value.offsetX).toBeLessThanOrEqual(0);
    expect(viewer.viewport.value.offsetY).toBeLessThanOrEqual(0);
  });

  it('заполняет кадр картой сразу, без полей по краям', () => {
    const map = ref<MapDetail | null>(detail());
    const activeVariant = ref<MapVariant | null>(variant());
    const selected = ref<MapHit | null>(null);
    const viewer = useMapViewer({ map, variant: activeVariant, selected });

    viewer.resize({ width: 400, height: 400 });
    const view = viewer.viewport.value;
    const world = { width: 1200, height: 900 };

    // Кадр шире пропорций карты: мир накрывает его по ширине, поля нет.
    expect(world.width * view.scale).toBeGreaterThanOrEqual(400);
    expect(world.height * view.scale).toBeGreaterThanOrEqual(400);
    expect(view.offsetX).toBeLessThanOrEqual(0);
    expect(view.offsetY).toBeLessThanOrEqual(0);
    expect(view.offsetX + world.width * view.scale).toBeGreaterThanOrEqual(400);
    expect(view.offsetY + world.height * view.scale).toBeGreaterThanOrEqual(400);
  });

  it('не уменьшает карту меньше кадра при зуме', () => {
    const map = ref<MapDetail | null>(detail());
    const activeVariant = ref<MapVariant | null>(variant());
    const selected = ref<MapHit | null>(null);
    const viewer = useMapViewer({ map, variant: activeVariant, selected });

    viewer.resize({ width: 400, height: 300 });
    const fitted = viewer.viewport.value.scale;
    for (let step = 0; step < 20; step += 1) viewer.zoomBy(0.8);

    const view = viewer.viewport.value;
    const world = { width: 1200, height: 900 };
    expect(view.scale).toBeCloseTo(fitted, 6);
    expect(world.width * view.scale).toBeGreaterThanOrEqual(400);
    expect(world.height * view.scale).toBeGreaterThanOrEqual(300);
    expect(view.offsetX).toBeLessThanOrEqual(0);
    expect(view.offsetX + world.width * view.scale).toBeGreaterThanOrEqual(400);
  });

  it('при росте кадра подтягивает масштаб, чтобы карта не оставляла фон', () => {
    const map = ref<MapDetail | null>(detail());
    const activeVariant = ref<MapVariant | null>(variant());
    const selected = ref<MapHit | null>(null);
    const viewer = useMapViewer({ map, variant: activeVariant, selected });

    viewer.resize({ width: 400, height: 300 });
    viewer.resize({ width: 1000, height: 300 });

    const view = viewer.viewport.value;
    expect(1200 * view.scale).toBeGreaterThanOrEqual(1000);
    expect(900 * view.scale).toBeGreaterThanOrEqual(300);
    expect(view.offsetX).toBeLessThanOrEqual(0);
    expect(view.offsetY).toBeLessThanOrEqual(0);
  });
});
