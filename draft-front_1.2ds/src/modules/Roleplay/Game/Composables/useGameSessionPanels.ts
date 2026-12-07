import { computed, onBeforeUnmount, ref, watch, type Ref } from 'vue';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';
import { SESSION_PANEL_META } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_META';
import { SESSION_PANEL_ORDER } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_ORDER';
import { SESSION_PANEL_STORAGE_PREFIX } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_STORAGE_PREFIX';

const MIN_PANEL_WIDTH = 260;
const MAX_PANEL_WIDTH = 720;

/** Версия записи раскладки: старые массивы не знали порядка панелей. */
const PANEL_STORAGE_VERSION = 2;

function defaultPanels(): SessionPanelLayout[] {
  return SESSION_PANEL_ORDER.map((id) => ({
    id,
    visible: SESSION_PANEL_META[id].visible,
    width: SESSION_PANEL_META[id].width,
    grow: false,
  }));
}

function isStoredPanel(value: unknown): value is { id: SessionPanelId; visible: boolean; width: number } {
  if (typeof value !== 'object' || value === null) return false;
  const candidate = value as Record<string, unknown>;

  return (
    typeof candidate.id === 'string' &&
    (SESSION_PANEL_ORDER as string[]).includes(candidate.id) &&
    typeof candidate.visible === 'boolean' &&
    typeof candidate.width === 'number'
  );
}

/**
 * Видимость, порядок и ширина панелей оболочки. Сцена забирает остаток ширины,
 * остальные держат пиксельную ширину. Порядок задаётся перестановкой иконок
 * панелей в рейле; раскладка переживает перезагрузку.
 */
export function useGameSessionPanels(gameId: Ref<number>) {
  const panels = ref<SessionPanelLayout[]>(defaultPanels());
  let resizing: { id: SessionPanelId; startX: number; startWidth: number } | null = null;

  const layout = computed<SessionPanelLayout[]>(() => {
    const visible = panels.value.filter((panel) => panel.visible);
    // Сцена — главный кусок: растягивается всегда, где бы ни стояла. Если её
    // скрыли, рабочую область забирает карта, затем последняя видимая панель.
    const growId =
      visible.find((panel) => panel.id === 'scene')?.id ??
      visible.find((panel) => panel.id === 'map')?.id ??
      visible.at(-1)?.id ??
      null;

    return panels.value.map((panel) => ({ ...panel, grow: panel.id === growId }));
  });

  function storageKey(): string {
    return `${SESSION_PANEL_STORAGE_PREFIX}.${gameId.value}`;
  }

  function load(): void {
    try {
      const raw = localStorage.getItem(storageKey());
      if (raw === null) return;
      const parsed: unknown = JSON.parse(raw);
      const legacy = Array.isArray(parsed);
      const rows: unknown = legacy ? parsed : (parsed as { panels?: unknown } | null)?.panels;
      if (!Array.isArray(rows)) return;
      const stored = rows.filter(isStoredPanel);
      // Старая запись не знала порядка: его задаёт новый канон, а ширины и видимость берём.
      const ordered = legacy ? [...SESSION_PANEL_ORDER] : [...new Set(stored.map((panel) => panel.id))];
      const defaults = defaultPanels();
      const defaultsById = new Map(defaults.map((panel) => [panel.id, panel]));
      for (const panel of defaults) {
        if (!ordered.includes(panel.id)) ordered.push(panel.id);
      }
      panels.value = ordered.flatMap((id) => {
        const panel = defaultsById.get(id);
        if (panel === undefined) return [];
        const saved = stored.find((item) => item.id === id);
        if (saved === undefined) return [panel];
        // Сцена не держит пиксельную ширину: её всё равно растягивает раскладка.
        const width = id === 'scene' || saved.width <= 0 ? panel.width : clampWidth(saved.width);

        return [{ ...panel, visible: saved.visible, width }];
      });
      // Карта и сцена — взаимоисключающие окна: старая запись могла держать оба.
      const mapPanel = panels.value.find((panel) => panel.id === 'map');
      const scenePanel = panels.value.find((panel) => panel.id === 'scene');
      if (mapPanel?.visible === true && scenePanel?.visible === true) {
        panels.value = panels.value.map((panel) => (panel.id === 'map' ? { ...panel, visible: false } : panel));
      }
      if (!panels.value.some((panel) => panel.visible)) {
        panels.value = defaultPanels();
      }
      if (legacy) save();
    } catch {
      panels.value = defaultPanels();
    }
  }

  function save(): void {
    try {
      localStorage.setItem(
        storageKey(),
        JSON.stringify({
          version: PANEL_STORAGE_VERSION,
          panels: panels.value.map(({ id, visible, width }) => ({
            id,
            visible,
            width: id === 'scene' ? 0 : width,
          })),
        }),
      );
    } catch {
      // Приватный режим браузера: размеры просто не переживут перезагрузку.
    }
  }

  function toggle(id: SessionPanelId): void {
    const target = panels.value.find((panel) => panel.id === id);
    if (target === undefined) return;
    const nextVisible = !target.visible;
    // Карта и сцена — взаимоисключающие окна: открытие одного закрывает другое.
    const exclusiveId: SessionPanelId | null =
      id === 'map' ? 'scene' : id === 'scene' ? 'map' : null;
    const next = panels.value.map((panel) => {
      if (panel.id === id) return { ...panel, visible: nextVisible };
      if (nextVisible && exclusiveId !== null && panel.id === exclusiveId) {
        return { ...panel, visible: false };
      }

      return panel;
    });
    if (!next.some((panel) => panel.visible)) return;
    panels.value = next;
    save();
  }

  /** Переставляет панель на место другой: порядок панелей и иконок общий. */
  function movePanel(from: SessionPanelId, to: SessionPanelId): void {
    if (from === to) return;
    const next = [...panels.value];
    const fromIndex = next.findIndex((panel) => panel.id === from);
    const toIndex = next.findIndex((panel) => panel.id === to);
    if (fromIndex < 0 || toIndex < 0) return;
    const [moved] = next.splice(fromIndex, 1);
    next.splice(toIndex, 0, moved);
    panels.value = next;
    save();
  }

  function clampWidth(width: number): number {
    return Math.round(Math.min(MAX_PANEL_WIDTH, Math.max(MIN_PANEL_WIDTH, width)));
  }

  function moveResize(event: PointerEvent): void {
    if (resizing === null) return;
    const width = clampWidth(resizing.startWidth + (event.clientX - resizing.startX));
    panels.value = panels.value.map((panel) => (panel.id === resizing?.id ? { ...panel, width } : panel));
  }

  function stopResize(): void {
    if (resizing !== null) save();
    resizing = null;
    window.removeEventListener('pointermove', moveResize);
    window.removeEventListener('pointerup', stopResize);
    window.removeEventListener('pointercancel', stopResize);
  }

  function startResize(id: SessionPanelId, event: PointerEvent): void {
    const panel = panels.value.find((item) => item.id === id);
    if (panel === undefined || event.button !== 0) return;
    event.preventDefault();
    resizing = { id, startX: event.clientX, startWidth: panel.width };
    window.addEventListener('pointermove', moveResize);
    window.addEventListener('pointerup', stopResize);
    window.addEventListener('pointercancel', stopResize);
  }

  watch(
    gameId,
    () => {
      panels.value = defaultPanels();
      load();
    },
    { immediate: true },
  );
  onBeforeUnmount(stopResize);

  return { layout, toggle, startResize, movePanel };
}
