import { createApp, defineComponent, h, nextTick, ref, watch } from 'vue';
import type { App, Ref } from 'vue';
import { createVuetify } from 'vuetify';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import ThemeEditorDialog from '@/modules/Core/UI/Component/Theme/ThemeEditorDialog.vue';

const VALID: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#bd1577',
  surface: '#fdf2f8',
  secondary: '#7b4bb7',
  tint: '#f9dcec',
};

function builtin(ref: string): AppTheme {
  const theme = BUILTIN_THEMES.find((item) => item.ref === ref);
  if (!theme) {
    throw new Error(`Нет встроенной темы «${ref}»`);
  }

  return theme;
}

function userTheme(id: number, title = `Тема ${id}`, seeds: ThemeSeeds = VALID): UserTheme {
  return { id, ref: `user-${id}`, title, seeds, createdAt: 1, updatedAt: 1 };
}

const SlotStub = defineComponent({
  setup(_, { attrs, slots }) {
    return () => h('div', attrs, slots.default?.());
  },
});

const VDialogStub = defineComponent({
  props: {
    modelValue: { type: Boolean, default: false },
    persistent: { type: [Boolean, String], default: false },
  },
  emits: ['update:modelValue', 'afterEnter', 'afterLeave'],
  setup(props, { attrs, emit, slots }) {
    watch(
      () => props.modelValue,
      (value) => {
        if (value) {
          void nextTick(() => emit('afterEnter'));
        } else {
          void nextTick(() => emit('afterLeave'));
        }
      },
      { immediate: true },
    );

    return () =>
      props.modelValue
        ? h('div', { ...attrs, class: 'dialog-stub' }, [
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
    placeholder: { type: String, default: '' },
    hint: { type: String, default: '' },
    errorMessages: { type: Array as () => string[], default: () => [] },
    disabled: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { emit, expose }) {
    const input = ref<HTMLInputElement | null>(null);
    expose({ focus: () => input.value?.focus() });

    return () =>
      h('div', { class: 'text-field-stub' }, [
        h('input', {
          ref: input,
          id: props.id || undefined,
          class: 'text-field-stub__input',
          value: props.modelValue,
          placeholder: props.placeholder,
          'aria-label': props.label,
          disabled: props.disabled,
          onInput: (event: Event) => {
            if (!props.disabled) {
              emit('update:modelValue', (event.target as HTMLInputElement).value);
            }
          },
        }),
        ...props.errorMessages.map((message) => h('p', { class: 'error-stub' }, message)),
        props.hint.length > 0 ? h('p', { class: 'hint-stub' }, props.hint) : null,
      ]);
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
          type: 'button',
          disabled: props.disabled,
          'data-loading': props.loading ? 'true' : undefined,
          onClick: () => emit('click'),
        },
        slots.default?.(),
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

const SLOT_COMPONENTS = [
  'v-card',
  'v-card-title',
  'v-card-text',
  'v-card-actions',
  'v-divider',
  'v-spacer',
  'v-radio',
  'v-theme-provider',
  'v-chip',
  'v-tabs',
  'v-tab',
  'v-list',
  'v-list-item',
  'v-table',
  'v-progress-linear',
  'v-badge',
];

let app: App | null = null;
let root: HTMLElement | null = null;

function installStubs(application: App): void {
  application.component('v-dialog', VDialogStub);
  application.component('v-text-field', VTextFieldStub);
  application.component('v-btn', VBtnStub);
  application.component('v-alert', VAlertStub);
  application.component('v-icon', VIconStub);
  application.component('v-radio-group', VRadioGroupStub);
  for (const name of SLOT_COMPONENTS) {
    application.component(name, SlotStub);
  }
}

function mountApp(component: Parameters<typeof createApp>[0], props: Record<string, unknown>): HTMLElement {
  app = createApp(component, props);
  app.use(
    createVuetify({
      theme: { defaultTheme: 'fairy', themes: themeManager.getBuiltInDefinitions() },
    }),
  );
  installStubs(app);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return root;
}

async function mountDialog(
  props: Record<string, unknown> = {},
  handlers: Record<string, (...args: unknown[]) => void> = {},
): Promise<HTMLElement> {
  const container = mountApp(ThemeEditorDialog, {
    modelValue: true,
    mode: 'create',
    sourceTheme: builtin('fairy'),
    themes: [],
    ...props,
    ...handlers,
  });
  await nextTick();
  await nextTick();

  return container;
}

function mountHost(): { container: HTMLElement; open: Ref<boolean> } {
  const open = ref(false);
  const Host = defineComponent({
    setup() {
      return () =>
        h('div', [
          h(
            'button',
            {
              id: 'editor-trigger',
              type: 'button',
              onClick: () => {
                open.value = true;
              },
            },
            'Открыть',
          ),
          h(ThemeEditorDialog, {
            modelValue: open.value,
            'onUpdate:modelValue': (value: boolean) => {
              open.value = value;
            },
            mode: 'create',
            sourceTheme: builtin('fairy'),
            themes: [],
          }),
        ]);
    },
  });
  const container = mountApp(Host, {});

  return { container, open };
}

function titleInput(container: HTMLElement): HTMLInputElement {
  const input = container.querySelector<HTMLInputElement>('input[aria-label="Название темы"]');
  if (!input) {
    throw new Error('Нет поля названия');
  }

  return input;
}

function fieldInput(container: HTMLElement, id: string): HTMLInputElement {
  const input = container.querySelector<HTMLInputElement>(`#${id}`);
  if (!input) {
    throw new Error(`Нет поля «${id}»`);
  }

  return input;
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

async function typeInto(container: HTMLElement, selector: string, value: string): Promise<void> {
  const input = container.querySelector<HTMLInputElement>(selector);
  if (!input) {
    throw new Error(`Нет поля «${selector}»`);
  }
  input.value = value;
  input.dispatchEvent(new Event('input'));
  await nextTick();
}

async function waitPreview(): Promise<void> {
  await new Promise((resolve) => {
    setTimeout(resolve, 200);
  });
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  document.body.innerHTML = '';
  app = null;
  root = null;
  vi.restoreAllMocks();
});

describe('ThemeEditorDialog', () => {
  it('create: пустое название и seed источника в полях', async () => {
    const container = await mountDialog({ sourceTheme: builtin('fairy') });

    expect(container.textContent).toContain('Новая тема');
    expect(titleInput(container).value).toBe('');
    expect(fieldInput(container, 'seed-primary').value).toBe(builtin('fairy').seeds.primary);
    expect(fieldInput(container, 'seed-surface').value).toBe(builtin('fairy').seeds.surface);
  });

  it('edit: поля заполнены названием и seed темы', async () => {
    const theme = userTheme(3, 'Моя тема');
    const container = await mountDialog({ mode: 'edit', theme, themes: [theme] });

    expect(container.textContent).toContain('Редактировать тему');
    expect(titleInput(container).value).toBe('Моя тема');
    expect(fieldInput(container, 'seed-primary').value).toBe(VALID.primary);
  });

  it('правка полей и сохранение эмитят канонический seed', async () => {
    const onSave = vi.fn();
    const container = await mountDialog({ sourceTheme: builtin('fairy') }, { onSave });

    await typeInto(container, 'input[aria-label="Название темы"]', 'Новая тема');
    await typeInto(container, '#seed-primary', '#112233');
    buttonByText(container, 'Сохранить').click();

    expect(onSave).toHaveBeenCalledTimes(1);
    const payload = onSave.mock.calls[0]?.[0] as { title: string; seeds: ThemeSeeds };
    expect(payload.title).toBe('Новая тема');
    expect(payload.seeds.primary).toBe('#112233');
  });

  it('сохранение нормализует hex к нижнему регистру', async () => {
    const onSave = vi.fn();
    const theme = userTheme(3, 'Моя тема', {
      schemaVersion: 1,
      mode: 'light',
      primary: '#BD1577',
      surface: '#FDF2F8',
      secondary: '#7B4BB7',
      tint: '#F9DCEC',
    });
    const container = await mountDialog({ mode: 'edit', theme, themes: [theme] }, { onSave });

    buttonByText(container, 'Сохранить').click();

    const payload = onSave.mock.calls[0]?.[0] as { seeds: ThemeSeeds };
    expect(payload.seeds).toEqual(VALID);
  });

  it('невалидный hex не эмитится и не меняет предпросмотр', async () => {
    const applyPreview = vi.spyOn(themeManager, 'applyPreview');
    const onSave = vi.fn();
    const theme = userTheme(3, 'Моя тема');
    const container = await mountDialog({ mode: 'edit', theme, themes: [theme] }, { onSave });
    await waitPreview();
    const applied = applyPreview.mock.calls.length;

    await typeInto(container, '#seed-primary', '#12');
    await waitPreview();

    expect(fieldInput(container, 'seed-primary').value).toBe('#12');
    expect(container.textContent).toContain('Введите цвет в формате #rrggbb');
    expect(applyPreview.mock.calls.length).toBe(applied);

    buttonByText(container, 'Сохранить').click();
    const payload = onSave.mock.calls[0]?.[0] as { seeds: ThemeSeeds };
    expect(payload.seeds.primary).toBe(VALID.primary);
  });

  it('ошибка контраста блокирует «Сохранить» и показывает числа', async () => {
    const bad = userTheme(5, 'Плохая', { schemaVersion: 1, mode: 'light', primary: '#fefefe', surface: '#ffffff' });
    const container = await mountDialog({ mode: 'edit', theme: bad, themes: [bad] });

    expect(buttonByText(container, 'Сохранить').disabled).toBe(true);
    expect(container.textContent).toContain('Ошибки контраста');
  });

  it('«Подстроить» применяет suggestion и показывает из → в', async () => {
    const fixable = userTheme(6, 'Поправимая', {
      schemaVersion: 1,
      mode: 'light',
      primary: '#b0b0b0',
      surface: '#fafafa',
    });
    const container = await mountDialog({ mode: 'edit', theme: fixable, themes: [fixable] });
    const before = fieldInput(container, 'seed-primary').value;

    buttonByText(container, 'Подстроить').click();
    await nextTick();

    expect(container.textContent).toContain('primary:');
    expect(container.textContent).toContain('→');
    expect(fieldInput(container, 'seed-primary').value).not.toBe(before);
    expect(buttonByText(container, 'Вернуть')).toBeTruthy();
  });

  it('неудачная подстройка показывает adjust-failed', async () => {
    const hopeless = userTheme(7, 'Безнадёжная', {
      schemaVersion: 1,
      mode: 'light',
      primary: '#1565c0',
      surface: '#767676',
    });
    const container = await mountDialog({ mode: 'edit', theme: hopeless, themes: [hopeless] });

    buttonByText(container, 'Подстроить').click();
    await nextTick();

    expect(container.textContent).toContain('Не удалось подобрать цвета автоматически');
  });

  it('отмена с изменениями спрашивает подтверждение', async () => {
    const onClose = vi.fn();
    const container = await mountDialog({}, { 'onUpdate:modelValue': onClose });
    await typeInto(container, 'input[aria-label="Название темы"]', 'Изменение');

    buttonByText(container, 'Отмена').click();
    await nextTick();
    expect(container.textContent).toContain('Отменить изменения?');
    expect(onClose).not.toHaveBeenCalled();

    buttonByText(container, 'Продолжить').click();
    await nextTick();
    expect(container.textContent).not.toContain('Отменить изменения?');

    buttonByText(container, 'Отмена').click();
    await nextTick();
    buttonByText(container, 'Отменить изменения').click();
    expect(onClose).toHaveBeenCalledWith(false);
  });

  it('Esc с изменениями не закрывает диалог молча, а спрашивает подтверждение', async () => {
    const onClose = vi.fn();
    const container = await mountDialog({}, { 'onUpdate:modelValue': onClose });
    await typeInto(container, 'input[aria-label="Название темы"]', 'Изменение');

    container.querySelector<HTMLButtonElement>('.dialog-stub__esc')?.click();
    await nextTick();

    expect(container.textContent).toContain('Отменить изменения?');
    expect(onClose).not.toHaveBeenCalled();

    buttonByText(container, 'Отменить изменения').click();
    await nextTick();

    expect(onClose).toHaveBeenCalledWith(false);
  });

  it('Esc без изменений закрывает диалог', async () => {
    const onClose = vi.fn();
    const container = await mountDialog({}, { 'onUpdate:modelValue': onClose });

    container.querySelector<HTMLButtonElement>('.dialog-stub__esc')?.click();
    await nextTick();

    expect(onClose).toHaveBeenCalledWith(false);
  });

  it('loading блокирует поля и кнопки, error показан текстом', async () => {
    const container = await mountDialog({ loading: true, error: 'Тема с таким названием уже есть' });

    expect(titleInput(container).disabled).toBe(true);
    expect(buttonByText(container, 'Сохранить').disabled).toBe(true);
    expect(container.querySelector('[role="alert"]')?.textContent).toContain('Тема с таким названием уже есть');
  });

  it('без валидной палитры показывает заглушку вместо предпросмотра', async () => {
    const bad: AppTheme = {
      ref: 'bad',
      title: 'Плохая',
      builtIn: false,
      seeds: { schemaVersion: 1, mode: 'light', primary: '#fefefe', surface: '#ffffff' },
    };
    const container = await mountDialog({ sourceTheme: bad });

    expect(container.textContent).toContain('Предпросмотр появится после исправления ошибок.');
    expect(container.querySelector('.token-swatches')).toBeNull();
  });

  it('диалог получает имя через aria-labelledby, образец предпросмотра inert', async () => {
    const container = await mountDialog();

    const dialog = container.querySelector('.dialog-stub');
    expect(dialog?.getAttribute('aria-labelledby')).toBe('theme-editor-title');
    expect(container.querySelector('#theme-editor-title')?.textContent).toContain('Новая тема');

    const preview = container.querySelector('.editor__preview');
    expect(preview?.hasAttribute('inert')).toBe(true);
    expect(preview?.getAttribute('aria-hidden')).toBe('true');
  });

  it('фокус: afterEnter ставит в название, после закрытия возвращается на триггер', async () => {
    const { container } = mountHost();
    const trigger = container.querySelector<HTMLButtonElement>('#editor-trigger');
    if (!trigger) {
      throw new Error('Нет кнопки-триггера');
    }
    trigger.focus();
    trigger.click();
    await nextTick();
    await nextTick();
    await nextTick();

    expect(document.activeElement).toBe(titleInput(document.body));

    buttonByText(document.body, 'Отмена').click();
    await nextTick();
    await nextTick();
    await nextTick();

    expect(document.activeElement).toBe(trigger);
  });
});
