import { createApp, defineComponent, h, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';
import { rulesetManifests } from '@/modules/Cards/Card/Mock/rulesetManifests';

vi.mock('@/modules/Cards/CardSet/Component/CardReferencePickerDialog.vue', () => ({
  default: {
    name: 'CardReferencePickerDialog',
    props: { modelValue: Boolean },
    emits: ['picked'],
    render: () => null,
  },
}));

import CardFieldEditor from '@/modules/Cards/CardSet/Component/CardFieldEditor.vue';

let root: HTMLElement | null = null;
let app: App | null = null;

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

function mountEditor(modelValue: TokenSpec[], onUpdate: (value: unknown) => void): void {
  const manifest = rulesetManifests[0]!.manifest as RuleSetManifest;
  app = createApp(CardFieldEditor, {
    field: { code: 'tokens', title: 'Фишки героя', type: 'tokens', required: false, active: true },
    modelValue,
    ruleset: 'dki',
    manifest,
    'onUpdate:modelValue': onUpdate,
  });
  app.component(
    'v-chip',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('span', slots.default?.()),
    }),
  );
  app.component(
    'v-btn',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('button', slots.default?.()),
    }),
  );
  app.component(
    'v-text-field',
    defineComponent({
      props: { modelValue: [String, Number] },
      emits: ['update:modelValue'],
      setup:
        (props, { emit }) =>
        () =>
          h('input', {
            value: String(props.modelValue ?? ''),
            onInput: (event: Event) => emit('update:modelValue', (event.target as HTMLInputElement).value),
          }),
    }),
  );
  root = document.createElement('div');
  app.mount(root);
}

describe('CardFieldEditor: tokens', () => {
  it('показывает записи и убирает выбранную фишку', () => {
    const updates: unknown[] = [];
    mountEditor(
      [
        { definitionId: 2, count: 1, name: 'Скелет' },
        { definitionId: 4, count: 3, name: 'Призрак' },
      ],
      (value) => updates.push(value),
    );

    expect(root!.textContent).toContain('Скелет');
    expect(root!.textContent).toContain('Призрак');
    const buttons = root!.querySelectorAll('button');
    buttons[0]!.click();

    expect(updates[0]).toEqual([{ definitionId: 4, count: 3, name: 'Призрак' }]);
  });

  it('меняет количество в допустимых пределах', () => {
    const updates: unknown[] = [];
    mountEditor([{ definitionId: 2, count: 1, name: 'Скелет' }], (value) => updates.push(value));

    const input = root!.querySelector('input')!;
    input.value = '5';
    input.dispatchEvent(new Event('input'));
    expect(updates[0]).toEqual([{ definitionId: 2, count: 5, name: 'Скелет' }]);

    input.value = '0';
    input.dispatchEvent(new Event('input'));
    expect(updates[1]).toEqual([{ definitionId: 2, count: 1, name: 'Скелет' }]);
  });
});
