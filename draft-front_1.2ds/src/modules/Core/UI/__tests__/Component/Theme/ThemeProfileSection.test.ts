import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import { createVuetify } from 'vuetify';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import { THEME_ERROR_MESSAGES } from '@/modules/Core/UI/Constant/Theme/Error/THEME_ERROR_MESSAGES';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { registerThemeApi } from '@/modules/Core/UI/init';
import { resetMockThemes } from '@/modules/Core/UI/Mock/mockThemes';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { themeStorage } from '@/modules/Core/UI/Service/Instance/themeStorage';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';
import ThemeProfileSection from '@/modules/Core/UI/Component/Theme/ThemeProfileSection.vue';

const SEEDS: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#bd1577',
  surface: '#fdf2f8',
  secondary: '#7b4bb7',
  tint: '#f9dcec',
};

function userTheme(id: number, title = `Тема ${id}`, seeds: ThemeSeeds = SEEDS): UserTheme {
  return { id, ref: `user-${id}`, title, seeds, createdAt: 1, updatedAt: 1 };
}

function accountState(overrides: Partial<ThemeAccountState> = {}): ThemeAccountState {
  return { themes: [], defaultThemeRef: null, pageThemes: {}, ...overrides };
}

function createApi(overrides: Partial<IThemeApi> = {}): IThemeApi {
  return {
    getState: async () => accountState(),
    createTheme: async (data) => userTheme(1, data.title, data.seeds),
    updateTheme: async (themeId, patch) => ({ ...userTheme(themeId), ...patch }),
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

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false }, loading: { type: Boolean, default: false } },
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

const VIconStub = defineComponent({
  setup(_, { slots }) {
    return () => h('i', slots.default?.());
  },
});

const VAlertStub = defineComponent({
  setup(_, { attrs, slots }) {
    return () => h('div', { ...attrs, class: 'alert-stub' }, slots.default?.());
  },
});

const VProgressCircularStub = defineComponent({
  setup() {
    return () => h('span', { class: 'progress-stub' });
  },
});

const VDialogStub = defineComponent({
  props: { modelValue: { type: Boolean, default: false } },
  emits: ['update:modelValue'],
  setup(props, { emit, slots }) {
    return () =>
      props.modelValue
        ? h('div', { class: 'dialog-stub' }, [
            h('button', { class: 'dialog-stub__esc', onClick: () => emit('update:modelValue', false) }, 'esc'),
            slots.default?.(),
          ])
        : null;
  },
});

const VTextFieldStub = defineComponent({
  props: {
    id: { type: String, default: '' },
    modelValue: { type: String, default: '' },
    label: { type: String, default: '' },
    errorMessages: { type: Array as () => string[], default: () => [] },
    disabled: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    return () =>
      h('div', [
        h('input', {
          id: props.id || undefined,
          class: 'text-field-stub',
          value: props.modelValue,
          'aria-label': props.label,
          disabled: props.disabled,
          onInput: (event: Event) => emit('update:modelValue', (event.target as HTMLInputElement).value),
        }),
        ...props.errorMessages.map((message) => h('p', { class: 'error-stub' }, message)),
      ]);
  },
});

const VRadioGroupStub = defineComponent({
  props: { modelValue: { type: String, default: '' }, disabled: { type: Boolean, default: false } },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    return () =>
      h(
        'select',
        {
          class: 'radio-group-stub',
          value: props.modelValue,
          disabled: props.disabled,
          onChange: (event: Event) => {
            if (!props.disabled) {
              emit('update:modelValue', (event.target as HTMLSelectElement).value);
            }
          },
        },
        [h('option', { value: 'light' }, 'Светлая'), h('option', { value: 'dark' }, 'Тёмная')],
      );
  },
});

const VChipStub = defineComponent({
  setup(_, { attrs, slots }) {
    return () => h('span', { ...attrs, class: 'chip-stub' }, slots.default?.());
  },
});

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

let app: App | null = null;
let root: HTMLElement | null = null;

async function mountSection(): Promise<{
  container: HTMLElement;
  theme: ThemeApplyPort;
  store: ReturnType<typeof useThemeStore>;
}> {
  const pinia = createPinia();
  setActivePinia(pinia);
  const store = useThemeStore();
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/',
        name: 'Home',
        component: { render: () => null },
        meta: { title: 'Главная' },
      },
    ],
  });
  app = createApp(ThemeProfileSection);
  app.use(pinia);
  app.use(router);
  const vuetify = createVuetify({
    theme: { defaultTheme: 'fairy', themes: themeManager.getBuiltInDefinitions() },
  });
  app.use(vuetify);
  app.component('v-card', SlotStub);
  app.component('v-card-item', SlotStub);
  app.component('v-card-title', SlotStub);
  app.component('v-card-text', SlotStub);
  app.component('v-card-actions', SlotStub);
  app.component('v-divider', SlotStub);
  app.component('v-spacer', SlotStub);
  app.component('v-btn', VBtnStub);
  app.component('v-icon', VIconStub);
  app.component('v-alert', VAlertStub);
  app.component('v-progress-circular', VProgressCircularStub);
  app.component('v-dialog', VDialogStub);
  app.component('v-text-field', VTextFieldStub);
  app.component('v-radio-group', VRadioGroupStub);
  app.component('v-chip', VChipStub);
  app.component('v-select', VSelectStub);
  app.component('v-theme-provider', SlotStub);
  app.component('v-radio', SlotStub);
  app.component('v-tabs', SlotStub);
  app.component('v-tab', SlotStub);
  app.component('v-list', SlotStub);
  app.component('v-list-item', SlotStub);
  app.component('v-table', SlotStub);
  app.component('v-progress-linear', SlotStub);
  app.component('v-badge', SlotStub);
  pageThemeRegistry.register(router.getRoutes());
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);
  await router.push('/');
  await router.isReady();

  return { container: root, theme: vuetify.theme, store };
}

function cards(container: HTMLElement): HTMLButtonElement[] {
  return Array.from(container.querySelectorAll<HTMLButtonElement>('.theme-option'));
}

function buttonByText(container: HTMLElement, text: string): HTMLButtonElement {
  const button = Array.from(container.querySelectorAll<HTMLButtonElement>('button')).find(
    (item) => item.textContent?.trim() === text,
  );
  if (!button) {
    throw new Error(`Нет кнопки «${text}»`);
  }

  return button;
}

function buttonByLabel(container: HTMLElement, label: string): HTMLButtonElement {
  const button = container.querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`);
  if (!button) {
    throw new Error(`Нет кнопки «${label}»`);
  }

  return button;
}

function dialog(container: HTMLElement): HTMLElement {
  const element = container.querySelector<HTMLElement>('.dialog-stub');
  if (!element) {
    throw new Error('Нет открытого диалога');
  }

  return element;
}

async function typeInto(container: HTMLElement, value: string, selector = '.text-field-stub'): Promise<void> {
  const input = container.querySelector<HTMLInputElement>(selector);
  if (!input) {
    throw new Error('Нет поля ввода');
  }
  input.value = value;
  input.dispatchEvent(new Event('input'));
  await nextTick();
}

beforeEach(() => {
  localStorage.clear();
  resetRegisteredApis();
  resetMockThemes();
  themeManager.replaceUserThemes([]);
  themeStorage.writeLastActiveScope('guest');
  pageThemeRegistry.clear();
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  localStorage.clear();
  vi.restoreAllMocks();
});

describe('ThemeProfileSection', () => {
  it('при пустом store показывает встроенные темы и подсказку гостя', async () => {
    const { container } = await mountSection();

    const group = container.querySelector('[role="group"]');
    expect(group?.getAttribute('aria-label')).toBe('Тема по умолчанию');
    const options = cards(container);
    expect(options).toHaveLength(6);
    expect(options.map((card) => card.getAttribute('aria-pressed'))).toEqual([
      'false',
      'false',
      'false',
      'false',
      'false',
      'false',
    ]);
    expect(container.textContent).toContain('Войдите, чтобы сохранить тему в аккаунте.');
    expect(container.textContent).toContain('У вас пока нет своих тем.');
    expect(container.textContent).toContain('Сейчас на странице: Фейская');
  });

  it('без загруженного аккаунта клик только применяет тему локально', async () => {
    const setDefaultTheme = vi.fn(async () => undefined);
    registerThemeApi(createApi({ setDefaultTheme }));
    const { container } = await mountSection();

    cards(container)[3]?.dispatchEvent(new Event('click'));
    await nextTick();

    expect(themeStorage.read('guest')?.activeRef).toBe('gobus');
    expect(setDefaultTheme).not.toHaveBeenCalled();
    expect(cards(container).some((card) => card.getAttribute('aria-pressed') === 'true')).toBe(false);
    expect(container.textContent).toContain('Сейчас на странице: Гобус');
  });

  it('показывает индикатор загрузки, пока getState не ответил', async () => {
    const gate = deferred<ThemeAccountState>();
    registerThemeApi(createApi({ getState: () => gate.promise }));
    const { container, store } = await mountSection();

    const pending = store.loadAccount(1);
    await nextTick();
    expect(container.textContent).toContain('Загружаем темы аккаунта…');

    gate.resolve(accountState());
    await pending;
    await nextTick();
    expect(container.textContent).not.toContain('Загружаем темы аккаунта…');
  });

  it('при загруженном аккаунте клик сохраняет default и блокирует карточки до ответа', async () => {
    const gate = deferred<void>();
    const theme = userTheme(3, 'Моя тема');
    const setDefaultTheme = vi.fn(() => gate.promise);
    registerThemeApi(createApi({ getState: async () => accountState({ themes: [theme] }), setDefaultTheme }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    const userCard = cards(container).find((card) => card.getAttribute('aria-label')?.includes('Моя тема'));
    userCard?.dispatchEvent(new Event('click'));
    await nextTick();

    expect(setDefaultTheme).toHaveBeenCalledWith('user-3');
    expect(cards(container).every((card) => card.disabled)).toBe(true);
    const resetButton = buttonByText(container, 'Сбросить по умолчанию');
    expect(resetButton.type).toBe('button');
    expect(resetButton.disabled).toBe(true);

    gate.resolve();
    await flushPromises();
    expect(cards(container).every((card) => card.disabled)).toBe(false);
    expect(buttonByText(container, 'Сбросить по умолчанию').disabled).toBe(false);
  });

  it('при defaultThemeRef выбранной помечена его карточка, а не активная', async () => {
    const theme = userTheme(3, 'Моя тема');
    registerThemeApi(
      createApi({ getState: async () => accountState({ themes: [theme], defaultThemeRef: theme.ref }) }),
    );
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    const selected = cards(container).filter((card) => card.getAttribute('aria-pressed') === 'true');
    expect(selected).toHaveLength(1);
    expect(selected[0]?.getAttribute('aria-label')).toBe('Тема Моя тема, светлая');
    const fairyCard = cards(container).find((card) => card.getAttribute('aria-label') === 'Тема Фейская, светлая');
    expect(fairyCard?.getAttribute('aria-pressed')).toBe('false');
  });

  it('ошибка setDefaultTheme откатывает карточку и показывает текст', async () => {
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)] }),
        setDefaultTheme: async () => {
          throw new ThemeApiError('THEME_CONFLICT', 'conflict');
        },
      }),
    );
    const { container, theme, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    buttonByLabel(container, 'Тема Гобус, светлая').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(container.textContent).toContain(THEME_ERROR_MESSAGES.THEME_CONFLICT);
    expect(cards(container).some((card) => card.getAttribute('aria-pressed') === 'true')).toBe(false);
    expect(theme.name.value).toBe('fairy');
    expect(container.textContent).toContain('Сейчас на странице: Фейская');
  });

  it('создаёт тему через редактор с отредактированным seed', async () => {
    const createTheme = vi.fn(async (data: { title: string; seeds: ThemeSeeds }) =>
      userTheme(3, data.title, data.seeds),
    );
    registerThemeApi(createApi({ getState: async () => accountState(), createTheme }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');

    buttonByText(container, 'Создать тему').dispatchEvent(new Event('click'));
    await nextTick();
    await typeInto(dialog(container), 'Новая тема', 'input[aria-label="Название темы"]');
    await typeInto(dialog(container), '#112233', '#seed-primary');
    buttonByText(dialog(container), 'Сохранить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(createTheme).toHaveBeenCalledWith({
      title: 'Новая тема',
      seeds: expect.objectContaining({ primary: '#112233' }),
    });
    expect(store.userThemes.map((theme) => theme.title)).toEqual(['Новая тема']);
    expect(container.textContent).toContain('Новая тема');
    expect(container.querySelector('.dialog-stub')).toBeNull();
    expect(applyForRoute).toHaveBeenCalledWith(expect.anything(), 'Home', {
      pageThemes: {},
      defaultThemeRef: null,
    });
  });

  it('изменяет только название: патч без seed, регистр hex не считается изменением', async () => {
    const theme = userTheme(3, 'Старое имя', {
      schemaVersion: 1,
      mode: 'light',
      primary: '#BD1577',
      surface: '#FDF2F8',
      secondary: '#7B4BB7',
      tint: '#F9DCEC',
    });
    const updateTheme = vi.fn(async (themeId: number, patch: UserThemePatch) => ({ ...theme, id: themeId, ...patch }));
    registerThemeApi(createApi({ getState: async () => accountState({ themes: [theme] }), updateTheme }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    buttonByLabel(container, 'Изменить тему Старое имя').dispatchEvent(new Event('click'));
    await nextTick();
    expect(dialog(container).querySelector<HTMLInputElement>('input[aria-label="Название темы"]')?.value).toBe(
      'Старое имя',
    );
    await typeInto(dialog(container), 'Новое имя', 'input[aria-label="Название темы"]');
    buttonByText(dialog(container), 'Сохранить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(updateTheme).toHaveBeenCalledWith(3, { title: 'Новое имя' });
    expect(store.userThemes[0]?.title).toBe('Новое имя');
  });

  it('изменение seed даёт патч только seeds', async () => {
    const theme = userTheme(3, 'Моя тема');
    const updateTheme = vi.fn(async (themeId: number, patch: UserThemePatch) => ({ ...theme, id: themeId, ...patch }));
    registerThemeApi(createApi({ getState: async () => accountState({ themes: [theme] }), updateTheme }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    buttonByLabel(container, 'Изменить тему Моя тема').dispatchEvent(new Event('click'));
    await nextTick();
    await typeInto(dialog(container), '#112233', '#seed-primary');
    buttonByText(dialog(container), 'Сохранить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(updateTheme).toHaveBeenCalledWith(3, { seeds: expect.objectContaining({ primary: '#112233' }) });
    expect(store.userThemes[0]?.seeds.primary).toBe('#112233');
  });

  it('ошибка сохранения показывается и не закрывает редактор', async () => {
    const theme = userTheme(3, 'Моя тема');
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [theme] }),
        updateTheme: async () => {
          throw new ThemeApiError('THEME_DUPLICATE', 'duplicate');
        },
      }),
    );
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    buttonByLabel(container, 'Изменить тему Моя тема').dispatchEvent(new Event('click'));
    await nextTick();
    await typeInto(dialog(container), 'Другое имя', 'input[aria-label="Название темы"]');
    buttonByText(dialog(container), 'Сохранить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(container.textContent).toContain(THEME_ERROR_MESSAGES.THEME_DUPLICATE);
    expect(container.querySelector('.dialog-stub')).not.toBeNull();
  });

  it('удаляет тему после подтверждения', async () => {
    const theme = userTheme(3, 'Моя тема');
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [theme], defaultThemeRef: theme.ref }),
        deleteTheme: async () => undefined,
      }),
    );
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');

    buttonByLabel(container, 'Удалить тему Моя тема').dispatchEvent(new Event('click'));
    await nextTick();
    expect(dialog(container).textContent).toContain('будет снята со страниц');
    buttonByText(dialog(container), 'Удалить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(store.userThemes).toEqual([]);
    expect(store.defaultThemeRef).toBeNull();
    expect(container.textContent).not.toContain('Моя тема');
    expect(applyForRoute).toHaveBeenCalledWith(expect.anything(), 'Home', {
      pageThemes: {},
      defaultThemeRef: null,
    });
  });

  it('при 20 темах гаснет создание и виден лимит', async () => {
    const themes = Array.from({ length: 20 }, (_, index) => userTheme(index + 1));
    registerThemeApi(createApi({ getState: async () => accountState({ themes }) }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    expect(container.textContent).toContain('Достигнут лимит в 20 тем.');
    expect(buttonByText(container, 'Создать тему').disabled).toBe(true);
  });

  it('ошибка загрузки показывает alert, retry применяет тему', async () => {
    registerThemeApi(
      createApi({
        getState: async () => {
          throw new ThemeApiError('INTERNAL', 'boom');
        },
      }),
    );
    const { container, theme, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();
    expect(container.querySelector('[role="alert"]')?.textContent).toContain(THEME_ERROR_MESSAGES.INTERNAL);

    const themeDto = userTheme(3);
    registerThemeApi(
      createApi({ getState: async () => accountState({ themes: [themeDto], defaultThemeRef: themeDto.ref }) }),
    );
    buttonByText(container, 'Повторить').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(store.error).toBeNull();
    expect(theme.name.value).toBe('user-3');
    expect(container.textContent).not.toContain(THEME_ERROR_MESSAGES.INTERNAL);
  });

  it('в DEV показывает кнопку галереи темы', async () => {
    const { container } = await mountSection();

    expect(container.textContent).toContain('Галерея темы');
  });

  it('после смены default применяет резолв маршрута, а не выбранную тему напрямую', async () => {
    registerThemeApi(createApi({ setDefaultTheme: async () => undefined }));
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');

    buttonByLabel(container, 'Тема Гобус, светлая').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(applyForRoute).toHaveBeenCalledWith(expect.anything(), 'Home', {
      pageThemes: {},
      defaultThemeRef: 'gobus',
    });
  });

  it('при переопределении страницы смена default не меняет активную тему', async () => {
    registerThemeApi(
      createApi({
        getState: async () => accountState({ pageThemes: { Home: 'gobus' } }),
        setDefaultTheme: async () => undefined,
      }),
    );
    const { container, theme, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();

    buttonByLabel(container, 'Тема Шасуи, тёмная').dispatchEvent(new Event('click'));
    await flushPromises();

    expect(store.defaultThemeRef).toBe('shasui');
    expect(theme.name.value).toBe('gobus');
    expect(container.textContent).toContain('Сейчас на странице: Гобус');
  });

  it('список страниц показывает переопределение и встроенный дефолт, select меняет назначение', async () => {
    const setPageTheme = vi.fn(async () => undefined);
    const clearPageTheme = vi.fn(async () => undefined);
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)], pageThemes: { Home: 'user-3' } }),
        setPageTheme,
        clearPageTheme,
      }),
    );
    const { container, store } = await mountSection();
    await store.loadAccount(1);
    await nextTick();
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');

    const select = container.querySelector<HTMLSelectElement>('select[aria-label="Тема страницы Главная"]');
    expect(select?.value).toBe('user-3');
    expect(container.textContent).toContain('По умолчанию: Орхан');

    if (!select) {
      throw new Error('Нет select темы Главной');
    }
    select.value = 'gobus';
    select.dispatchEvent(new Event('change'));
    await flushPromises();
    expect(setPageTheme).toHaveBeenCalledWith('Home', 'gobus');
    expect(applyForRoute).toHaveBeenCalledWith(expect.anything(), 'Home', {
      pageThemes: { Home: 'gobus' },
      defaultThemeRef: null,
    });

    buttonByLabel(container, 'Сбросить тему страницы Главная').dispatchEvent(new Event('click'));
    await flushPromises();
    expect(clearPageTheme).toHaveBeenCalledWith('Home');
    expect(applyForRoute).toHaveBeenLastCalledWith(expect.anything(), 'Home', {
      pageThemes: {},
      defaultThemeRef: null,
    });
  });

  it('без загруженного аккаунта действия страниц заблокированы', async () => {
    const { container } = await mountSection();

    const select = container.querySelector<HTMLSelectElement>('select[aria-label="Тема страницы CardTable"]');
    expect(select?.disabled).toBe(true);
    expect(buttonByLabel(container, 'Сбросить тему страницы CardTable').disabled).toBe(true);
  });
});
