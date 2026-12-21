import { createApp, defineComponent, h } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ThemePreviewSample from '@/modules/Core/UI/Component/Theme/ThemePreviewSample.vue';

const SLOT_COMPONENTS = [
  'v-card',
  'v-card-title',
  'v-card-text',
  'v-btn',
  'v-alert',
  'v-chip',
  'v-text-field',
  'v-tabs',
  'v-tab',
  'v-list',
  'v-list-item',
  'v-table',
  'v-progress-linear',
  'v-divider',
  'v-badge',
  'v-icon',
] as const;

const TELEPORT_SPIES = {
  'v-dialog': vi.fn(),
  'v-menu': vi.fn(),
  'v-snackbar': vi.fn(),
  'v-tooltip': vi.fn(),
} as const;

function slotStub(): ReturnType<typeof defineComponent> {
  return defineComponent({
    setup(_, { slots, attrs }) {
      return () => h('div', attrs, slots.default?.());
    },
  });
}

function teleportStub(name: keyof typeof TELEPORT_SPIES): ReturnType<typeof defineComponent> {
  return defineComponent({
    setup() {
      return () => {
        TELEPORT_SPIES[name]();

        return h('div');
      };
    },
  });
}

let app: App | null = null;
let root: HTMLElement | null = null;

function mountSample(): HTMLElement {
  app = createApp(ThemePreviewSample);
  for (const name of SLOT_COMPONENTS) {
    app.component(name, slotStub());
  }
  for (const name of Object.keys(TELEPORT_SPIES) as (keyof typeof TELEPORT_SPIES)[]) {
    app.component(name, teleportStub(name));
  }
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return root;
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  for (const spy of Object.values(TELEPORT_SPIES)) {
    spy.mockClear();
  }
  vi.restoreAllMocks();
});

describe('ThemePreviewSample', () => {
  it('рендерит секции образца и основные роли', () => {
    const container = mountSample();

    expect(container.querySelectorAll('.preview-sample__section')).toHaveLength(5);
    for (const text of ['Текст и поверхности', 'Кнопки', 'Обратная связь', 'Поля и навигация', 'Данные и индикаторы']) {
      expect(container.textContent).toContain(text);
    }
    for (const text of ['Flat', 'Tonal', 'Outlined', 'Disabled', 'Ошибка', 'Предупреждение', 'Успех', 'Информация']) {
      expect(container.textContent).toContain(text);
    }
  });

  it('не использует телепортируемые компоненты', () => {
    mountSample();

    for (const [name, spy] of Object.entries(TELEPORT_SPIES)) {
      expect(spy, name).not.toHaveBeenCalled();
    }
  });
});
