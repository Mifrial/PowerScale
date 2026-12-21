import { createApp, defineComponent, h, nextTick, ref, type App, type Ref } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';
import ThemePageOverrideList from '@/modules/Core/UI/Component/Theme/ThemePageOverrideList.vue';

const VSelectStub = defineComponent({
  props: {
    modelValue: { type: String, default: '' },
    items: { type: Array as () => { title: string; value: string }[], default: () => [] },
    disabled: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { attrs, emit }) {
    return () =>
      h(
        'select',
        {
          ...attrs,
          class: 'select-stub',
          value: props.modelValue,
          disabled: props.disabled,
          onChange: (event: Event) => emit('update:modelValue', (event.target as HTMLSelectElement).value),
        },
        props.items.map((item) => h('option', { value: item.value }, item.title)),
      );
  },
});

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false } },
  emits: ['click'],
  setup(props, { attrs, emit, slots }) {
    return () =>
      h(
        'button',
        {
          ...attrs,
          disabled: props.disabled,
          onClick: () => emit('click'),
        },
        slots.default?.(),
      );
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

function mountList(initial: { pageThemes?: Record<string, string>; saving?: boolean; actionsDisabled?: boolean }): {
  container: HTMLElement;
  pageThemes: Ref<Record<string, string>>;
  saving: Ref<boolean>;
  actionsDisabled: Ref<boolean>;
  set: ReturnType<typeof vi.fn>;
  clear: ReturnType<typeof vi.fn>;
} {
  const pageThemes = ref(initial.pageThemes ?? {});
  const saving = ref(initial.saving ?? false);
  const actionsDisabled = ref(initial.actionsDisabled ?? false);
  const set = vi.fn();
  const clear = vi.fn();
  const Root = defineComponent({
    setup() {
      return () =>
        h(ThemePageOverrideList, {
          pageThemes: pageThemes.value,
          availableThemes: [...BUILTIN_THEMES],
          saving: saving.value,
          actionsDisabled: actionsDisabled.value,
          onSet: set,
          onClear: clear,
        });
    },
  });
  app = createApp(Root);
  app.component('v-select', VSelectStub);
  app.component('v-btn', VBtnStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return { container: root, pageThemes, saving, actionsDisabled, set, clear };
}

function selectByLabel(container: HTMLElement, label: string): HTMLSelectElement {
  const select = container.querySelector<HTMLSelectElement>(`select[aria-label="${label}"]`);
  if (!select) {
    throw new Error(`Нет select «${label}»`);
  }

  return select;
}

function buttonByLabel(container: HTMLElement, label: string): HTMLButtonElement {
  const button = container.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`);
  if (!button) {
    throw new Error(`Нет кнопки «${label}»`);
  }

  return button;
}

beforeEach(() => {
  pageThemeRegistry.clear();
  pageThemeRegistry.register([
    { name: 'Home', path: '/', meta: { title: 'Главная' } },
    { name: 'CardTable', path: '/cards/tables/:tableId', meta: { title: 'Стол' } },
  ]);
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  vi.restoreAllMocks();
});

describe('ThemePageOverrideList', () => {
  it('группирует строки и показывает CardTable со встроенным дефолтом без переопределения', () => {
    const { container } = mountList({ pageThemes: { Home: 'gobus' } });

    expect(container.textContent).toContain('Главная');
    expect(container.textContent).toContain('Карты');
    expect(selectByLabel(container, 'Тема страницы Главная').value).toBe('gobus');
    expect(container.textContent).toContain('По умолчанию: Орхан');
    expect(selectByLabel(container, 'Тема страницы Стол').value).toBe('');
  });

  it('select «По умолчанию страницы» эмитит clear, выбор темы — set, тот же ref ничего не эмитит', async () => {
    const { container, set, clear } = mountList({ pageThemes: { Home: 'gobus' } });
    const select = selectByLabel(container, 'Тема страницы Главная');

    select.value = '';
    select.dispatchEvent(new Event('change'));
    await nextTick();
    expect(clear).toHaveBeenCalledWith('Home');
    expect(set).not.toHaveBeenCalled();

    select.value = 'gobus';
    select.dispatchEvent(new Event('change'));
    await nextTick();
    expect(set).not.toHaveBeenCalled();

    select.value = 'shasui';
    select.dispatchEvent(new Event('change'));
    await nextTick();
    expect(set).toHaveBeenCalledWith('Home', 'shasui');
  });

  it('недоступный ref остаётся отдельным пунктом, чтобы его можно было снять', () => {
    const { container } = mountList({ pageThemes: { Home: 'user-99' } });
    const select = selectByLabel(container, 'Тема страницы Главная');

    expect(select.value).toBe('user-99');
    expect([...select.options].map((option) => option.textContent)).toContain('user-99 (недоступна)');
  });

  it('кнопка сброса эмитит clear и отключается без переопределения', () => {
    const { container, clear } = mountList({ pageThemes: { Home: 'gobus' } });

    buttonByLabel(container, 'Сбросить тему страницы Главная').click();

    expect(clear).toHaveBeenCalledWith('Home');
    expect(buttonByLabel(container, 'Сбросить тему страницы Стол').disabled).toBe(true);
  });

  it('actionsDisabled и saving отключают select и сброс', async () => {
    const { container, saving } = mountList({ pageThemes: { Home: 'gobus' }, actionsDisabled: true });
    expect(selectByLabel(container, 'Тема страницы Главная').disabled).toBe(true);
    expect(buttonByLabel(container, 'Сбросить тему страницы Главная').disabled).toBe(true);

    saving.value = true;
    await nextTick();
    expect(selectByLabel(container, 'Тема страницы Главная').disabled).toBe(true);
  });
});
