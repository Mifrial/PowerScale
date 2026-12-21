import { createApp, defineComponent, h, nextTick, ref, type App } from 'vue';
import { createVuetify } from 'vuetify';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { ThemeStorage } from '@/modules/Core/UI/Service/Theme/ThemeStorage';
import ThemeGalleryDialog from '@/modules/Core/UI/Component/Theme/ThemeGalleryDialog.vue';

vi.mock('@/modules/Core/UI/Component/Theme/ThemeComponentSamples.vue', () => ({
  default: {
    name: 'ThemeComponentSamplesStub',
    render: () => null,
  },
}));

const SlotStub = defineComponent({
  setup(_, { slots }) {
    return () => h('div', slots.default?.());
  },
});

const VDialogStub = defineComponent({
  props: {
    modelValue: { type: Boolean, default: false },
    fullscreen: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { emit, slots }) {
    return () =>
      props.modelValue
        ? h('div', { class: 'dialog-stub' }, [
            h('button', {
              class: 'dialog-stub__esc',
              onClick: () => emit('update:modelValue', false),
            }),
            slots.default?.(),
          ])
        : null;
  },
});

const VBtnStub = defineComponent({
  emits: ['click'],
  setup(_, { attrs, emit, slots }) {
    return () =>
      h(
        'button',
        {
          ...attrs,
          type: 'button',
          onClick: () => emit('click'),
        },
        slots.default?.(),
      );
  },
});

const VIconStub = defineComponent({
  setup(_, { slots }) {
    return () => h('i', slots.default?.());
  },
});

interface SelectItem {
  title: string;
  value: string;
}

const VSelectStub = defineComponent({
  props: {
    modelValue: { type: String, default: '' },
    items: { type: Array<SelectItem>, default: () => [] },
    label: { type: String, default: '' },
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    return () =>
      h(
        'select',
        {
          'aria-label': props.label,
          onChange: (event: Event) => emit('update:modelValue', (event.target as HTMLSelectElement).value),
        },
        props.items.map((item) =>
          h('option', { value: item.value, selected: item.value === props.modelValue }, item.title),
        ),
      );
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

function mountGallery(): HTMLElement {
  const Host = defineComponent({
    setup() {
      const open = ref(true);

      return () =>
        h(ThemeGalleryDialog, {
          modelValue: open.value,
          'onUpdate:modelValue': (value: boolean) => {
            open.value = value;
          },
        });
    },
  });

  app = createApp(Host);
  app.use(
    createVuetify({
      theme: { defaultTheme: 'fairy', themes: themeManager.getBuiltInDefinitions() },
    }),
  );
  app.component('v-dialog', VDialogStub);
  app.component('v-card', SlotStub);
  app.component('v-toolbar', SlotStub);
  app.component('v-toolbar-title', SlotStub);
  app.component('v-divider', SlotStub);
  app.component('v-card-text', SlotStub);
  app.component('v-btn', VBtnStub);
  app.component('v-icon', VIconStub);
  app.component('v-select', VSelectStub);
  root = document.createElement('div');
  app.mount(root);

  return root;
}

beforeEach(() => {
  localStorage.clear();
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  localStorage.clear();
});

describe('ThemeGalleryDialog', () => {
  it('открывается fullscreen-диалогом с заголовком и доступным селектором шести тем', () => {
    const container = mountGallery();
    expect(container.querySelector('.dialog-stub')).not.toBeNull();
    expect(container.textContent).toContain('Галерея темы');

    const select = container.querySelector<HTMLSelectElement>('select');
    expect(select?.getAttribute('aria-label')).toBe('Тема');
    expect(Array.from(select?.options ?? []).map((option) => option.textContent)).toEqual([
      'Фейская',
      'Шасуи',
      'Ледяное королевство',
      'Гобус',
      'Орхан',
      'Обыденность',
    ]);
    expect(select?.value).toBe('fairy');
  });

  it('показывает все 39 токенов палитры активной темы', () => {
    const container = mountGallery();
    const swatches = Array.from(container.querySelectorAll('.token-swatch'));
    expect(swatches).toHaveLength(39);
    expect(swatches[0]?.textContent).toContain('background');
    expect(swatches.some((swatch) => swatch.textContent?.includes('focus-ring'))).toBe(true);
    expect(swatches.some((swatch) => swatch.textContent?.includes('shadow-color'))).toBe(true);
  });

  it('переключает тему селектором и пересобирает палитру', async () => {
    const container = mountGallery();
    const before = container.querySelector('.token-swatch__value')?.textContent;

    const select = container.querySelector<HTMLSelectElement>('select');
    if (select) {
      select.value = 'gobus';
      select.dispatchEvent(new Event('change'));
    }
    await nextTick();

    expect(select?.value).toBe('gobus');
    expect(new ThemeStorage().read('guest')?.activeRef).toBe('gobus');
    expect(container.querySelector('.token-swatch__value')?.textContent).not.toBe(before);
  });

  it('закрывается кнопкой и событием VDialog (Esc) через update:modelValue', async () => {
    const container = mountGallery();
    const close = container.querySelector<HTMLButtonElement>('[aria-label="Закрыть галерею"]');
    expect(close?.type).toBe('button');

    close?.dispatchEvent(new Event('click'));
    await nextTick();
    expect(container.querySelector('.dialog-stub')).toBeNull();

    app?.unmount();
    root?.remove();
    const reopened = mountGallery();
    reopened.querySelector<HTMLButtonElement>('.dialog-stub__esc')?.dispatchEvent(new Event('click'));
    await nextTick();
    expect(reopened.querySelector('.dialog-stub')).toBeNull();
  });
});
