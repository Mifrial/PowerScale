/**
 * Индекс вставки по ближайшему центру элемента списка.
 *
 * Нужен drag-and-drop доски: при неопределённой геометрии (пустая зона,
 * внутренний скролл, jsdom) возвращает -1, а вызывающий применяет fallback.
 *
 * @param event Событие drag-and-drop.
 * @param container Контейнер с элементами.
 * @param itemSelector Селектор элементов списка.
 */
export function findDropIndex(event: DragEvent, container: HTMLElement | null, itemSelector: string): number {
  if (container === null) return -1;
  const items = Array.from(container.querySelectorAll<HTMLElement>(itemSelector));
  if (items.length === 0) return -1;
  let bestIndex = -1;
  let bestDistance = Number.POSITIVE_INFINITY;
  items.forEach((item, index) => {
    const rect = item.getBoundingClientRect();
    const centerX = rect.left + rect.width / 2;
    const centerY = rect.top + rect.height / 2;
    const distance = (event.clientX - centerX) ** 2 + (event.clientY - centerY) ** 2;
    if (distance < bestDistance) {
      bestDistance = distance;
      bestIndex = index;
    }
  });
  if (bestIndex < 0) return -1;
  const rect = items[bestIndex]?.getBoundingClientRect();
  if (!rect) return bestIndex;
  const after = event.clientY > rect.top + rect.height / 2 || event.clientX > rect.left + rect.width / 2;

  return after ? bestIndex + 1 : bestIndex;
}
