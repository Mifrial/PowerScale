import { onUnmounted } from 'vue';

/** Компактный образ перетаскивания: браузер иначе тянет всю панель результатом dragstart. */
export function useFileDragGhost() {
  let ghost: HTMLElement | null = null;

  function cleanup(): void {
    ghost?.remove();
    ghost = null;
  }

  function start(event: DragEvent, label: string, payload: string): void {
    if (!event.dataTransfer) return;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', payload);
    cleanup();
    const element = document.createElement('div');
    element.textContent = label;
    Object.assign(element.style, {
      position: 'fixed',
      top: '-1000px',
      left: '-1000px',
      padding: '8px 12px',
      borderRadius: '8px',
      background: 'rgb(var(--v-theme-surface))',
      color: 'rgb(var(--v-theme-on-surface))',
      boxShadow: '0 2px 8px rgba(var(--v-theme-scrim), 0.24)',
      fontSize: '14px',
      whiteSpace: 'nowrap',
    });
    const host = document.querySelector('.v-application') ?? document.body;
    host.appendChild(element);
    ghost = element;
    event.dataTransfer.setDragImage(element, 12, 16);
  }

  function end(): void {
    cleanup();
  }

  onUnmounted(cleanup);

  return { start, end };
}
