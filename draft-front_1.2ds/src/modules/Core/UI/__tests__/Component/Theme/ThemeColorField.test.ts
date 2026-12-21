import { createApp, defineComponent, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import ThemeColorField from '@/modules/Core/UI/Component/Theme/ThemeColorField.vue';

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
          onInput: (event: Event) => emit('update:modelValue', (event.target as HTMLInputElement).value),
        }),
        props.hint.length > 0 ? h('p', { id: `${props.id}-hint` }, props.hint) : null,
        ...props.errorMessages.map((message) => h('p', { id: `${props.id}-messages` }, message)),
      ]);
    };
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

interface FieldState {
  modelValue: string | undefined;
  isAuto: boolean | undefined;
  emitted: (string | undefined)[];
}

let app: App | null = null;
let root: HTMLElement | null = null;

function mountField(initial: Partial<FieldState> & { disabled?: boolean } = {}): {
  container: HTMLElement;
  state: FieldState;
} {
  const state = reactive<FieldState>({
    modelValue: initial.modelValue,
    isAuto: initial.isAuto,
    emitted: [],
  });
  app = createApp({
    setup() {
      return () =>
        h(ThemeColorField, {
          id: 'seed-secondary',
          label: 'Дополнительный цвет',
          hint: 'необязательно',
          derivedColor: '#7b4bb7',
          modelValue: state.modelValue,
          isAuto: state.isAuto,
          disabled: initial.disabled ?? false,
          'onUpdate:modelValue': (value: string | undefined) => {
            state.emitted.push(value);
            state.modelValue = value;
            if (state.isAuto !== undefined) {
              state.isAuto = value === undefined;
            }
          },
        });
    },
  });
  app.component('v-text-field', VTextFieldStub);
  app.component('v-btn', VBtnStub);
  root = document.createElement('div');
  document.body.appendChild(root);
  app.mount(root);

  return { container: root, state };
}

function textInput(container: HTMLElement): HTMLInputElement {
  const input = container.querySelector<HTMLInputElement>('.text-field-stub__input');
  if (!input) {
    throw new Error('Нет текстового поля');
  }

  return input;
}

function typeHex(container: HTMLElement, value: string): void {
  const input = textInput(container);
  input.value = value;
  input.dispatchEvent(new Event('input'));
}

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

describe('ThemeColorField', () => {
  it('невалидный hex не эмитится и показывается ошибкой', async () => {
    const { container, state } = mountField({ modelValue: undefined });

    typeHex(container, '#12');
    await nextTick();
    expect(state.emitted).toEqual([]);
    expect(container.textContent).toContain('Введите цвет в формате #rrggbb');

    typeHex(container, '#12345g');
    await nextTick();
    expect(textInput(container).value).toBe('#12345');
    expect(state.emitted).toEqual([]);

    typeHex(container, '#123456');
    await nextTick();
    expect(state.emitted).toEqual(['#123456']);
    expect(container.textContent).not.toContain('Введите цвет в формате #rrggbb');
  });

  it('blur нормализует регистр к нижнему', async () => {
    const { container, state } = mountField({ modelValue: undefined });

    typeHex(container, '#AABBCC');
    await nextTick();
    textInput(container).dispatchEvent(new Event('focusout', { bubbles: true }));
    await nextTick();

    expect(state.emitted).toEqual(['#AABBCC', '#aabbcc']);
    expect(textInput(container).value).toBe('#aabbcc');
  });

  it('очистка обязательного поля на blur возвращает прежнее значение', async () => {
    const { container, state } = mountField({ modelValue: '#112233' });

    typeHex(container, '');
    await nextTick();
    expect(state.emitted).toEqual([]);

    textInput(container).dispatchEvent(new Event('focusout', { bubbles: true }));
    await nextTick();

    expect(textInput(container).value).toBe('#112233');
    expect(state.emitted).toEqual([]);
  });

  it('в авто выведенный цвет не эмитится, первое действие снимает флаг', async () => {
    const { container, state } = mountField({ modelValue: undefined, isAuto: true });

    expect(container.querySelector<HTMLInputElement>('input[type="color"]')?.value).toBe('#7b4bb7');
    expect(textInput(container).placeholder).toBe('#7b4bb7');
    expect(state.emitted).toEqual([]);
    expect(container.querySelector('button')).toBeNull();

    typeHex(container, '#112233');
    await nextTick();

    expect(state.emitted).toEqual(['#112233']);
    expect(state.isAuto).toBe(false);
    expect(container.textContent).toContain('Сбросить в авто');
  });

  it('«Сбросить в авто» убирает ключ и возвращает авто-состояние', async () => {
    const { container, state } = mountField({ modelValue: '#112233', isAuto: false });

    const button = container.querySelector<HTMLButtonElement>('button');
    button?.click();
    await nextTick();

    expect(state.emitted).toEqual([undefined]);
    expect(state.modelValue).toBeUndefined();
    expect(state.isAuto).toBe(true);
    expect(container.querySelector('button')).toBeNull();
  });

  it('label связан с полем, а ошибка доступна через aria-describedby', async () => {
    const { container } = mountField({ modelValue: undefined });
    const input = textInput(container);
    expect(container.querySelector('label')?.getAttribute('for')).toBe(input.id);

    typeHex(container, '#12');
    await nextTick();

    const describedBy = input.getAttribute('aria-describedby');
    expect(describedBy).toContain('seed-secondary-messages');
    expect(container.querySelector('#seed-secondary-messages')?.textContent).toContain('#rrggbb');
  });

  it('disabled блокирует и пикер, и текстовое поле', () => {
    const { container } = mountField({ modelValue: '#112233', disabled: true });

    expect(textInput(container).disabled).toBe(true);
    expect(container.querySelector<HTMLInputElement>('input[type="color"]')?.disabled).toBe(true);
  });
});
