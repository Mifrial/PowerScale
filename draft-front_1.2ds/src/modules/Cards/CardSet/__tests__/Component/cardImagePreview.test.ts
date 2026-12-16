import { createApp, h, nextTick } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import { registerCardSetsApi } from '@/modules/Cards/CardSet/init';
import CardImagePreview from '@/modules/Cards/CardSet/Component/CardImagePreview.vue';

const summary: CardFileSummary = {
  id: 7,
  publicId: 'a'.repeat(32),
  width: 100,
  height: 150,
  contentBox: null,
};

let root: HTMLElement | null = null;

beforeEach(() => {
  serviceLocator.reset();
  registerCardSetsApi({
    getCardImageUrl: (fileId: number) => `/api/cards/image/${fileId}`,
  } as unknown as ICardSetsApi);
});

afterEach(() => {
  root?.remove();
  root = null;
});

describe('CardImagePreview', () => {
  it('сообщает об ошибке загрузки с fileId и показывает заглушку', async () => {
    const onLoadError = vi.fn();
    const app = createApp(CardImagePreview, {
      fileId: 7,
      summary,
      alt: 'Карта',
      onLoadError,
    });
    app.component('v-icon', { render: () => h('span') });
    root = document.createElement('div');
    app.mount(root);

    const image = root.querySelector('img');
    expect(image?.getAttribute('src')).toBe('/api/cards/image/7');
    image!.dispatchEvent(new Event('error'));
    await nextTick();

    expect(onLoadError).toHaveBeenCalledWith(7);
    expect(root.querySelector('img')).toBeNull();
    expect(root.querySelector('.card-image-preview__placeholder')).not.toBeNull();
  });

  it('без fileId передаёт id сводки', async () => {
    const onLoadError = vi.fn();
    const app = createApp(CardImagePreview, {
      summary,
      onLoadError,
    });
    app.component('v-icon', { render: () => h('span') });
    root = document.createElement('div');
    app.mount(root);

    root.querySelector('img')!.dispatchEvent(new Event('error'));
    await nextTick();

    expect(onLoadError).toHaveBeenCalledWith(7);
  });
});
