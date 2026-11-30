import { computed, onBeforeUnmount, ref, watch, type Ref } from 'vue';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';
import { SESSION_PANEL_META } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_META';
import { SESSION_PANEL_ORDER } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_ORDER';
import { SESSION_PANEL_STORAGE_PREFIX } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_STORAGE_PREFIX';

const MIN_PANEL_WIDTH = 260;
const MAX_PANEL_WIDTH = 720;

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
 * Видимость и ширина панелей оболочки. Последняя видимая панель растягивается,
 * остальные держат пиксельную ширину; размеры переживают перезагрузку.
 */
export function useGameSessionPanels(gameId: Ref<number>) {
  const panels = ref<SessionPanelLayout[]>(defaultPanels());
  let resizing: { id: SessionPanelId; startX: number; startWidth: number } | null = null;

  const layout = computed<SessionPanelLayout[]>(() => {
    const visible = panels.value.filter((panel) => panel.visible);
    const lastVisibleId = visible.at(-1)?.id ?? null;

    return panels.value.map((panel) => ({ ...panel, grow: panel.id === lastVisibleId }));
  });

  function storageKey(): string {
    return `${SESSION_PANEL_STORAGE_PREFIX}.${gameId.value}`;
  }

  function load(): void {
    try {
      const raw = localStorage.getItem(storageKey());
      if (raw === null) return;
      const parsed: unknown = JSON.parse(raw);
      if (!Array.isArray(parsed)) return;
      const stored = parsed.filter(isStoredPanel);
      panels.value = defaultPanels().map((panel) => {
        const saved = stored.find((item) => item.id === panel.id);

        return saved === undefined ? panel : { ...panel, visible: saved.visible, width: clampWidth(saved.width) };
      });
      if (!panels.value.some((panel) => panel.visible)) {
        panels.value = defaultPanels();
      }
    } catch {
      panels.value = defaultPanels();
    }
  }

  function save(): void {
    try {
      localStorage.setItem(
        storageKey(),
        JSON.stringify(panels.value.map(({ id, visible, width }) => ({ id, visible, width }))),
      );
    } catch {
      // Приватный режим браузера: размеры просто не переживут перезагрузку.
    }
  }

  function toggle(id: SessionPanelId): void {
    const next = panels.value.map((panel) => (panel.id === id ? { ...panel, visible: !panel.visible } : panel));
    if (!next.some((panel) => panel.visible)) return;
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

  return { layout, toggle, startResize };
}
