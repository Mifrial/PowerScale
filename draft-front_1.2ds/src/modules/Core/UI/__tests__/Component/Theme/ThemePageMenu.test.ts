import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { createPinia, setActivePinia } from 'pinia';
import { createVuetify } from 'vuetify';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import { THEME_ERROR_MESSAGES } from '@/modules/Core/UI/Constant/Theme/Error/THEME_ERROR_MESSAGES';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { registerThemeApi } from '@/modules/Core/UI/init';
import { resetMockThemes } from '@/modules/Core/UI/Mock/mockThemes';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { themeStorage } from '@/modules/Core/UI/Service/Instance/themeStorage';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';
import ThemePageMenu from '@/modules/Core/UI/Component/Theme/ThemePageMenu.vue';

function accountState(overrides: Partial<ThemeAccountState> = {}): ThemeAccountState {
  return { themes: [], defaultThemeRef: null, pageThemes: {}, ...overrides };
}

function userTheme(id: number): UserTheme {
  return {
    id,
    ref: `user-${id}`,
    title: `Тема ${id}`,
    seeds: { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' },
    createdAt: 1,
    updatedAt: 1,
  };
}

function createApi(overrides: Partial<IThemeApi> = {}): IThemeApi {
  return {
    getState: async () => accountState(),
    createTheme: async () => userTheme(1),
    updateTheme: async (themeId) => userTheme(themeId),
    deleteTheme: async () => undefined,
    setDefaultTheme: async () => undefined,
    setPageTheme: async () => undefined,
    clearPageTheme: async () => undefined,
    ...overrides,
  };
}

function deferred<T>() {
  let resolve: (value: T) => void = () => undefined;
  let reject: (reason?: unknown) => void = () => undefined;
  const promise = new Promise<T>((res, rej) => {
    resolve = res;
    reject = rej;
  });

  return { promise, resolve, reject };
}

async function flushPromises(): Promise<void> {
  await new Promise((resolve) => {
    setTimeout(resolve, 0);
  });
}

const SlotStub = defineComponent({
  setup(_, { slots }) {
    return () => h('div', slots.default?.());
  },
});

const VMenuStub = defineComponent({
  props: { modelValue: { type: Boolean, default: false } },
  emits: ['update:modelValue'],
  setup(props, { emit, slots }) {
    return () =>
      h('div', { class: 'menu-stub' }, [
        slots.activator?.({
          props: {
            onClick: () => emit('update:modelValue', !props.modelValue),
            'aria-expanded': String(props.modelValue),
          },
        }),
        props.modelValue ? h('div', { class: 'menu-stub__content' }, slots.default?.()) : null,
      ]);
  },
});

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false } },
  setup(props, { attrs, slots }) {
    return () => h('button', { ...attrs, disabled: props.disabled }, slots.default?.());
  },
});

const VListItemStub = defineComponent({
  props: { title: { type: String, default: '' }, disabled: { type: Boolean, default: false } },
  emits: ['click'],
  setup(props, { emit, slots }) {
    return () =>
      h(
        'button',
        {
          class: 'list-item-stub',
          disabled: props.disabled,
          onClick: () => emit('click'),
        },
        [slots.prepend?.(), props.title, slots.append?.()],
      );
  },
});

const VAlertStub = defineComponent({
  setup(_, { attrs, slots }) {
    return () => h('div', { ...attrs, class: 'alert-stub' }, slots.default?.());
  },
});

const VIconStub = defineComponent({
  setup(_, { slots }) {
    return () => h('i', slots.default?.());
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

function mountMenu(pageKey?: string): {
  container: HTMLElement;
  store: ReturnType<typeof useThemeStore>;
  theme: ReturnType<typeof createVuetify>['theme'];
} {
  const pinia = createPinia();
  setActivePinia(pinia);
  const store = useThemeStore();
  app = createApp(ThemePageMenu, { pageKey });
  app.use(pinia);
  const vuetify = createVuetify({
    theme: { defaultTheme: 'fairy', themes: themeManager.getBuiltInDefinitions() },
  });
  app.use(vuetify);
  app.component('v-menu', VMenuStub);
  app.component('v-card', SlotStub);
  app.component('v-divider', SlotStub);
  app.component('v-list', SlotStub);
  app.component('v-list-item', VListItemStub);
  app.component('v-btn', VBtnStub);
  app.component('v-icon', VIconStub);
  app.component('v-alert', VAlertStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return { container: root, store, theme: vuetify.theme };
}

function activator(container: HTMLElement): HTMLButtonElement {
  const button = container.querySelector<HTMLButtonElement>('button[aria-haspopup="menu"]');
  if (!button) {
    throw new Error('Нет кнопки меню темы страницы');
  }

  return button;
}

function listItemByText(container: HTMLElement, text: string): HTMLButtonElement {
  const item = Array.from(container.querySelectorAll<HTMLButtonElement>('.list-item-stub')).find((button) =>
    button.textContent?.includes(text),
  );
  if (!item) {
    throw new Error(`Нет пункта «${text}»`);
  }

  return item;
}

beforeEach(() => {
  localStorage.clear();
  resetRegisteredApis();
  resetMockThemes();
  themeManager.replaceUserThemes([]);
  themeStorage.writeLastActiveScope('guest');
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
  localStorage.clear();
  vi.restoreAllMocks();
});

describe('ThemePageMenu', () => {
  it('скрыто без pageKey', () => {
    const { container } = mountMenu();

    expect(container.querySelector('.menu-stub')).toBeNull();
  });

  it('подпись страницы и aria-label берутся из реестра, меню показывает список тем', async () => {
    registerThemeApi(createApi());
    const { container, store } = mountMenu('Home');
    await store.loadAccount(1);
    await nextTick();

    const button = activator(container);
    expect(button.getAttribute('aria-label')).toBe('Тема страницы: Главная');
    button.click();
    await nextTick();

    const content = container.querySelector('.menu-stub__content');
    expect(content?.textContent).toContain('Тема страницы');
    expect(content?.textContent).not.toContain('Главная');
    expect(content?.textContent).toContain('Фейская');
    expect(content?.textContent).toContain('Орхан');
  });

  it('выбор темы вызывает store-действие и применяет тему страницы', async () => {
    const setPageTheme = vi.fn(async () => undefined);
    registerThemeApi(createApi({ setPageTheme }));
    const { container, store, theme } = mountMenu('Home');
    await store.loadAccount(1);
    activator(container).click();
    await nextTick();

    listItemByText(container, 'Гобус').click();
    await flushPromises();

    expect(setPageTheme).toHaveBeenCalledWith('Home', 'gobus');
    expect(store.pageThemes).toEqual({ Home: 'gobus' });
    expect(themeStorage.read('user-1')?.pageThemes).toEqual({ Home: 'gobus' });
    expect(theme.name.value).toBe('gobus');
  });

  it('сброс вызывает clearPageTheme и возвращает тему по умолчанию', async () => {
    const clearPageTheme = vi.fn(async () => undefined);
    registerThemeApi(
      createApi({ getState: async () => accountState({ pageThemes: { Home: 'gobus' } }), clearPageTheme }),
    );
    const { container, store, theme } = mountMenu('Home');
    await store.loadAccount(1);
    activator(container).click();
    await nextTick();

    listItemByText(container, 'Сбросить тему страницы').click();
    await flushPromises();

    expect(clearPageTheme).toHaveBeenCalledWith('Home');
    expect(store.pageThemes).toEqual({});
    expect(theme.name.value).toBe('fairy');
  });

  it('гостю показывает подсказку вместо списка', async () => {
    const { container } = mountMenu('Home');
    activator(container).click();
    await nextTick();

    const hint = container.querySelector('[aria-live="polite"]');
    expect(hint?.textContent).toContain('Войдите, чтобы настроить тему страницы');
    expect(container.querySelector('.list-item-stub')).toBeNull();
  });

  it('ошибка откатывает выбор и показывает alert', async () => {
    registerThemeApi(
      createApi({
        setPageTheme: async () => {
          throw new ThemeApiError('INTERNAL', 'boom');
        },
      }),
    );
    const { container, store } = mountMenu('Home');
    await store.loadAccount(1);
    activator(container).click();
    await nextTick();

    listItemByText(container, 'Гобус').click();
    await flushPromises();

    expect(store.pageThemes).toEqual({});
    expect(container.querySelector('[role="alert"]')?.textContent).toContain(THEME_ERROR_MESSAGES.INTERNAL);
  });

  it('saving блокирует повторный выбор', async () => {
    const gate = deferred<void>();
    const setPageTheme = vi.fn(() => gate.promise);
    registerThemeApi(createApi({ setPageTheme }));
    const { container, store } = mountMenu('Home');
    await store.loadAccount(1);
    activator(container).click();
    await nextTick();

    listItemByText(container, 'Гобус').click();
    await nextTick();
    expect(store.saving).toBe(true);
    listItemByText(container, 'Орхан').click();
    expect(setPageTheme).toHaveBeenCalledTimes(1);

    gate.resolve();
    await flushPromises();
    expect(store.saving).toBe(false);
  });

  it('поздний ответ после размонтирования не применяет тему', async () => {
    const gate = deferred<void>();
    registerThemeApi(createApi({ setPageTheme: () => gate.promise }));
    const { container, store } = mountMenu('Home');
    await store.loadAccount(1);
    activator(container).click();
    await nextTick();
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');

    listItemByText(container, 'Гобус').click();
    applyForRoute.mockClear();
    app?.unmount();
    app = null;
    gate.resolve();
    await flushPromises();

    expect(applyForRoute).not.toHaveBeenCalled();
  });
});
