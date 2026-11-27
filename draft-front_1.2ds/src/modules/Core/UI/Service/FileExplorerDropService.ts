import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';

/** Правила drop вconductоре: Placement по позиции курсора внутри строки. */
export class FileExplorerDropService {
  /** Позиция по высоте строки → размещение папки: до / внутрь / после. */
  folderPlacement(ratio: number): TreeDropPlacement {
    if (ratio < 0.25) return 'before';
    if (ratio > 0.75) return 'after';

    return 'child';
  }

  /** Позиция по высоте строки → вставка файла до или после строки. */
  filePlacement(ratio: number): 'before' | 'after' {
    return ratio < 0.5 ? 'before' : 'after';
  }

  /** Доля высоты строки под курсором; инвариант — 0..1. */
  ratio(event: DragEvent): number {
    const target = event.currentTarget;
    if (!(target instanceof HTMLElement)) return 0.5;
    const rect = target.getBoundingClientRect();
    if (rect.height <= 0) return 0.5;

    return Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
  }
}
