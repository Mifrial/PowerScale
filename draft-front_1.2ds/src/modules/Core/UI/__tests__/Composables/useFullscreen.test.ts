import { createApp } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useFullscreen, type FullscreenHandle } from '@/modules/Core/UI/Composables/useFullscreen';

function mountFullscreen(target: () => HTMLElement | null, onChange?: () => void): FullscreenHandle {
  let handle: FullscreenHandle | undefined;
  const app = createApp({
    setup() {
      handle = useFullscreen(target, onChange);

      return () => null;
    },
  });
  const root = document.createElement('div');
  app.mount(root);
  if (handle === undefined) throw new Error('useFullscreen не смонтирован');

  return handle;
}

describe('useFullscreen', () => {
  it('разворачивает элемент и сообщает о входе в режим', async () => {
    const element = document.createElement('div');
    const requestFullscreen = vi.fn().mockResolvedValue(undefined);
    element.requestFullscreen = requestFullscreen;
    const onChange = vi.fn();
    const handle = mountFullscreen(() => element, onChange);

    await handle.open();

    expect(handle.full.value).toBe(true);
    expect(requestFullscreen).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalled();
  });

  it('повторное переключение снимает режим', async () => {
    const handle = mountFullscreen(() => null);

    await handle.toggle();
    expect(handle.full.value).toBe(true);

    await handle.toggle();
    expect(handle.full.value).toBe(false);
  });

  it('сбрасывает состояние, когда режим снял браузер', async () => {
    const handle = mountFullscreen(() => null);
    await handle.open();

    document.dispatchEvent(new Event('fullscreenchange'));

    expect(handle.full.value).toBe(false);
  });
});
