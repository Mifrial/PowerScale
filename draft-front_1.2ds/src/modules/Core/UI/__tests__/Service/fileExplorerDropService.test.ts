import { describe, expect, it } from 'vitest';
import { FileExplorerDropService } from '@/modules/Core/UI/Service/FileExplorerDropService';

const service = new FileExplorerDropService();

describe('FileExplorerDropService', () => {
  it('определяет размещение папки по доле высоты строки', () => {
    expect(service.folderPlacement(0.1)).toBe('before');
    expect(service.folderPlacement(0.5)).toBe('child');
    expect(service.folderPlacement(0.9)).toBe('after');
  });

  it('определяет вставку файла до или после строки', () => {
    expect(service.filePlacement(0.49)).toBe('before');
    expect(service.filePlacement(0.51)).toBe('after');
  });

  it('ограничивает долю курсора пределами строки', () => {
    const element = document.createElement('div');
    element.getBoundingClientRect = () => ({ top: 100, height: 40 }) as DOMRect;
    const event = { currentTarget: element, clientY: 50 } as unknown as DragEvent;
    expect(service.ratio(event)).toBe(0);
    expect(service.ratio({ ...event, clientY: 200 } as DragEvent)).toBe(1);
    expect(service.ratio({ ...event, clientY: 120 } as DragEvent)).toBe(0.5);
  });
});
