import { ref } from 'vue';
import { beforeEach, describe, expect, it } from 'vitest';
import { useGameSessionPanels } from '@/modules/Roleplay/Game/Composables/useGameSessionPanels';
import { SESSION_PANEL_STORAGE_PREFIX } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_STORAGE_PREFIX';

const storageKey = `${SESSION_PANEL_STORAGE_PREFIX}.5`;

describe('useGameSessionPanels', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  it('ставит сцену в середину и растягивает её, а не последнюю панель', () => {
    const panels = useGameSessionPanels(ref(5));

    expect(panels.layout.value.map((panel) => panel.id)).toEqual(['initiative', 'map', 'scene', 'chat']);
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.grow).toBe(true);
    expect(panels.layout.value.find((panel) => panel.id === 'chat')?.grow).toBe(false);
  });

  it('переставляет панели по иконкам рейла и запоминает порядок', () => {
    const first = useGameSessionPanels(ref(5));
    first.movePanel('scene', 'chat');

    expect(first.layout.value.map((panel) => panel.id)).toEqual(['initiative', 'map', 'chat', 'scene']);

    const second = useGameSessionPanels(ref(5));
    expect(second.layout.value.map((panel) => panel.id)).toEqual(['initiative', 'map', 'chat', 'scene']);
  });

  it('берёт ширины и видимость из старой раскладки, но порядок — новый', () => {
    localStorage.setItem(
      storageKey,
      JSON.stringify([
        { id: 'initiative', visible: true, width: 400 },
        { id: 'chat', visible: false, width: 500 },
        { id: 'scene', visible: true, width: 0 },
      ]),
    );

    const panels = useGameSessionPanels(ref(5));

    expect(panels.layout.value.map((panel) => panel.id)).toEqual(['initiative', 'map', 'scene', 'chat']);
    expect(panels.layout.value.find((panel) => panel.id === 'initiative')?.width).toBe(400);
    expect(panels.layout.value.find((panel) => panel.id === 'chat')?.visible).toBe(false);
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.grow).toBe(true);
  });

  it('растягивает последнюю видимую панель, когда сцена скрыта', () => {
    const panels = useGameSessionPanels(ref(5));
    panels.toggle('scene');

    expect(panels.layout.value.find((panel) => panel.id === 'chat')?.grow).toBe(true);
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.visible).toBe(false);
  });

  it('отдаёт остаток ширины карте, когда сцена скрыта', () => {
    const panels = useGameSessionPanels(ref(5));
    panels.toggle('scene');
    panels.toggle('map');

    expect(panels.layout.value.find((panel) => panel.id === 'map')?.grow).toBe(true);
    expect(panels.layout.value.find((panel) => panel.id === 'chat')?.grow).toBe(false);
  });

  it('делает карту и сцену взаимоисключающими окнами', () => {
    const panels = useGameSessionPanels(ref(5));

    panels.toggle('map');
    expect(panels.layout.value.find((panel) => panel.id === 'map')?.visible).toBe(true);
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.visible).toBe(false);

    panels.toggle('scene');
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.visible).toBe(true);
    expect(panels.layout.value.find((panel) => panel.id === 'map')?.visible).toBe(false);
  });

  it('при старой раскладке с двумя окнами оставляет сцену', () => {
    localStorage.setItem(
      storageKey,
      JSON.stringify({
        version: 2,
        panels: [
          { id: 'initiative', visible: false, width: 340 },
          { id: 'map', visible: true, width: 560 },
          { id: 'scene', visible: true, width: 0 },
          { id: 'chat', visible: true, width: 420 },
        ],
      }),
    );

    const panels = useGameSessionPanels(ref(5));

    expect(panels.layout.value.find((panel) => panel.id === 'map')?.visible).toBe(false);
    expect(panels.layout.value.find((panel) => panel.id === 'scene')?.visible).toBe(true);
  });
});
