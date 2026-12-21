import { createApp, defineComponent, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import ThemeSeedForm from '@/modules/Core/UI/Component/Theme/ThemeSeedForm.vue';

const MINIMAL: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };

const VTextFieldStub = defineComponent({
  inheritAttrs: false,
  props: {
    id: { type: String, default: '' },
    modelValue: { type: String, default: '' },
    placeholder: { type: String, default: '' },
    hint: { type: String, default: '' },
    errorMessages: { type: Array as () => string[], default: () => [] },
    disabled: { type: Boolean, default: false },
  },
  emits: ['update:modelValue'],
  setup(props, { attrs, emit }) {
    return () => {
      const describedBy =
        [
          props.hint.length > 0 ? `${props.id}-hint` : null,
          props.errorMessages.length > 0 ? `${props.id}-messages` : null,
        ]
          .filter((item) => item !== null)
          .join(' ') || undefined;

      return h('div', { ...attrs, class: 'text-field-stub' }, [
        h('input', {
          id: props.id,
          class: 'text-field-stub__input',
          value: props.modelValue,
          placeholder: props.placeholder,
          disabled: props.disabled,
          'aria-describedby': describedBy,
          onInput: (event: Event) => {
            if (!props.disabled) {
              emit('update:modelValue', (event.target as HTMLInputElement).value);
            }
          },
        }),
        props.hint.length > 0 ? h('p', { id: `${props.id}-hint` }, props.hint) : null,
        ...props.errorMessages.map((message) => h('p', { id: `${props.id}-messages` }, message)),
      ]);
    };
  },
});

const VRadioGroupStub = defineComponent({
  props: {
    modelValue: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
  },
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

const VBtnStub = defineComponent({
  props: { disabled: { type: Boolean, default: false } },
  emits: ['click'],
  setup(props, { emit, slots }) {
    return () =>
      h('button', { type: 'button', disabled: props.disabled, onClick: () => emit('click') }, slots.default?.());
  },
});

interface FormState {
  seeds: ThemeSeeds;
  emitted: ThemeSeeds[];
}

let app: App | null = null;
let root: HTMLElement | null = null;

function mountForm(initialSeeds: ThemeSeeds = MINIMAL, disabled = false): { container: HTMLElement; state: FormState } {
  const state = reactive<FormState>({ seeds: structuredClone(initialSeeds), emitted: [] });
  app = createApp({
    setup() {
      return () =>
        h(ThemeSeedForm, {
          seeds: state.seeds,
          derivedSecondary: '#7b4bb7',
          derivedTint: '#f9dcec',
          disabled,
          'onUpdate:seeds': (next: ThemeSeeds) => {
            state.emitted.push(next);
            state.seeds = next;
          },
        });
    },
  });
  app.component('v-text-field', VTextFieldStub);
  app.component('v-radio-group', VRadioGroupStub);
  app.component('v-btn', VBtnStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return { container: root, state };
}

function fieldInput(container: HTMLElement, id: string): HTMLInputElement {
  const input = container.querySelector<HTMLInputElement>(`#${id}`);
  if (!input) {
    throw new Error(`Нет поля «${id}»`);
  }

  return input;
}

async function typeInto(container: HTMLElement, id: string, value: string): Promise<void> {
  const input = fieldInput(container, id);
  input.value = value;
  input.dispatchEvent(new Event('input'));
  await nextTick();
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

describe('ThemeSeedForm', () => {
  it('смена режима эмитит полный seed', async () => {
    const { container, state } = mountForm();
    const select = container.querySelector<HTMLSelectElement>('.radio-group-stub');
    if (!select) {
      throw new Error('Нет радиогруппы');
    }

    select.value = 'dark';
    select.dispatchEvent(new Event('change'));
    await nextTick();

    expect(state.seeds.mode).toBe('dark');
    expect(state.emitted).toHaveLength(1);
    expect(state.emitted[0]).toEqual({ schemaVersion: 1, mode: 'dark', primary: '#bd1577', surface: '#fdf2f8' });
  });

  it('каждое цветовое поле эмитит канонический набор', async () => {
    const { container, state } = mountForm();

    await typeInto(container, 'seed-primary', '#112233');
    expect(state.emitted[0]).toEqual({ schemaVersion: 1, mode: 'light', primary: '#112233', surface: '#fdf2f8' });

    await typeInto(container, 'seed-surface', '#eef0f2');
    expect(state.emitted[1]).toEqual({ schemaVersion: 1, mode: 'light', primary: '#112233', surface: '#eef0f2' });

    await typeInto(container, 'seed-secondary', '#445566');
    expect(state.emitted[2]).toEqual({
      schemaVersion: 1,
      mode: 'light',
      primary: '#112233',
      surface: '#eef0f2',
      secondary: '#445566',
    });

    await typeInto(container, 'seed-tint', '#778899');
    expect(state.emitted[3]).toEqual({
      schemaVersion: 1,
      mode: 'light',
      primary: '#112233',
      surface: '#eef0f2',
      secondary: '#445566',
      tint: '#778899',
    });
  });

  it('авто-поле показывает выведенный цвет, а первое действие и сброс меняют ключ', async () => {
    const { container, state } = mountForm();
    expect(container.textContent).toContain('авто: #7b4bb7');
    expect(fieldInput(container, 'seed-secondary').placeholder).toBe('#7b4bb7');

    await typeInto(container, 'seed-secondary', '#445566');
    expect(state.seeds.secondary).toBe('#445566');
    const field = fieldInput(container, 'seed-secondary').closest('.color-field');
    const reset = field?.querySelector<HTMLButtonElement>('button');
    expect(reset?.textContent?.trim()).toBe('Сбросить в авто');

    reset?.click();
    await nextTick();

    expect('secondary' in state.seeds).toBe(false);
    expect(container.textContent).toContain('авто: #7b4bb7');
    expect(fieldInput(container, 'seed-secondary').closest('.color-field')?.querySelector('button')).toBeNull();
  });

  it('disabled блокирует эмиты полей и режима', async () => {
    const { container, state } = mountForm(MINIMAL, true);
    const select = container.querySelector<HTMLSelectElement>('.radio-group-stub');
    expect(fieldInput(container, 'seed-primary').disabled).toBe(true);
    expect(select?.disabled).toBe(true);

    await typeInto(container, 'seed-primary', '#112233');
    select?.dispatchEvent(new Event('change'));
    await nextTick();

    expect(state.emitted).toEqual([]);
  });
});
