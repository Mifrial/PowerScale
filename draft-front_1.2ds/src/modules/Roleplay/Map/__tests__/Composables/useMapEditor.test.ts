import { ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import type { MapDraftApi } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import { useMapEditor } from '@/modules/Roleplay/Map/Composables/useMapEditor';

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
    canEdit: true,
    variants: [
      {
        id: 1,
        label: 'Основная',
        fromMinutes: null,
        sortOrder: 0,
        baseFile: null,
        millimetersPerPixel: 1000,
        isDefault: true,
      },
    ],
    nodes: [
      {
        id: 7,
        name: 'Аустан',
        shortInfo: '',
        linkedMapId: null,
        linkedMap: null,
        icon: '',
        placements: [{ variantId: 1, x: 100, y: 100, isPresent: true, labelOverride: '' }],
      },
    ],
    areas: [],
    groups: [],
    lines: [
      {
        id: 8,
        variantId: 1,
        color: '#4fc3f7',
        speed: 1,
        points: [
          [100, 200],
          [300, 200],
        ],
        widths: [10, 10],
        handles: [],
        segments: [],
        colorBlend: 0,
        decor: {},
        label: 'Река',
        isPresent: true,
        sortOrder: 0,
      },
    ],
    symbols: [],
  };
}

/** Редактор на карте с одним узлом; сцена меньше мира, чтобы панорама не упиралась в край. */
function setup(editing: boolean) {
  const map = ref<MapDetail | null>(detail());
  const variant = ref<MapVariant | null>(map.value?.variants[0] ?? null);
  const selected = ref<MapHit | null>(null);
  const draft = {
    beginHistory: vi.fn(),
    endHistory: vi.fn(),
    cancelHistory: vi.fn(),
    moveNode: vi.fn(),
  } as unknown as MapDraftApi;

  const editor = useMapEditor({
    map,
    variant,
    selected,
    draft,
    editing: ref(editing),
    onOpenNode: () => {},
    onCreateNode: () => {},
    onCreateCity: () => {},
    onCreateArea: () => {},
    onCreateRect: () => {},
    onCreateLine: () => {},
    onCalibrate: () => {},
  });
  editor.resize({ width: 600, height: 500 });

  return { editor, draft, selected };
}

describe('useMapEditor: просмотр не двигает объекты', () => {
  it('протяжка по узлу панорамирует карту', () => {
    const { editor, draft } = setup(false);
    const start = { ...editor.viewport.value };

    editor.onPointerDown([100, 100], { x: 100, y: 100 }, 0);
    editor.onPointerMove([108, 108], { x: 108, y: 108 });
    editor.onPointerUp([108, 108]);

    expect(draft.moveNode).not.toHaveBeenCalled();
    expect(editor.viewport.value.offsetX - start.offsetX).toBe(8);
    expect(editor.viewport.value.offsetY - start.offsetY).toBe(8);
  });

  it('клик по узлу выбирает его, но не открывает', () => {
    const { editor, selected } = setup(false);

    editor.onPointerDown([100, 100], { x: 100, y: 100 }, 0);
    editor.onPointerUp([100, 100]);

    expect(selected.value).toEqual({ kind: 'node', id: 7 });
  });

  it('клик по ленте не открывает технический объект', () => {
    const { editor, selected } = setup(false);

    editor.onPointerDown([200, 200], { x: 200, y: 200 }, 0);
    editor.onPointerUp([200, 200]);

    expect(selected.value).toBeNull();
  });

  it('в редакторе та же лента выбирается', () => {
    const { editor, selected } = setup(true);

    editor.onPointerDown([200, 200], { x: 200, y: 200 }, 0);
    editor.onPointerUp([200, 200]);

    expect(selected.value).toEqual({ kind: 'line', id: 8 });
  });

  it('в редакторе тот же жест переносит узел', () => {
    const { editor, draft } = setup(true);
    const start = { ...editor.viewport.value };

    editor.onPointerDown([100, 100], { x: 100, y: 100 }, 0);
    editor.onPointerMove([130, 130], { x: 130, y: 130 });
    editor.onPointerUp([130, 130]);

    expect(draft.moveNode).toHaveBeenCalledWith(7, 1, [130, 130]);
    expect(editor.viewport.value).toEqual(start);
  });
});
