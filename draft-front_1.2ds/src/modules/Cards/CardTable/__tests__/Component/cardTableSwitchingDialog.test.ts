import { createApp, defineComponent, h, nextTick, provide, ref, type App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { registerCardTableApi } from '@/modules/Cards/CardTable/init';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import CardTableOverrideDialog from '@/modules/Cards/CardTable/Component/Board/CardTableOverrideDialog.vue';

const passthrough = (tag: string) =>
  defineComponent({
    setup(_, { slots }) {
      return () => h(tag, slots.default?.());
    },
  });

const VSelectStub = defineComponent({
  setup() {
    return () => h('div');
  },
});

const InputStub = defineComponent({
  props: { modelValue: { type: [String, Number], default: '' } },
  emits: ['update:modelValue'],
  setup(props, { attrs, emit }) {
    return () =>
      h('input', {
        ...attrs,
        value: props.modelValue,
        onInput: (event: Event) => emit('update:modelValue', (event.target as HTMLInputElement).value),
      });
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
          onClick: () => emit('click'),
        },
        slots.default?.(),
      );
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

beforeEach(() => {
  serviceLocator.reset();
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

function saveButton(): HTMLButtonElement | null {
  const buttons = Array.from(root?.querySelectorAll('button') ?? []);
  const found = buttons.find((button) => button.textContent?.includes('Сохранить'));

  return (found as HTMLButtonElement | undefined) ?? null;
}

describe('CardTableOverrideDialog: switching', () => {
  it('не отправляет мутацию из открытого диалога во время switching и закрывает диалог', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const zone = detail.zones.find((entry) => entry.cards.some((card) => !card.hidden && card.definition !== null));
    if (!zone) throw new Error('zone expected');
    const card = zone.cards.find((entry) => !entry.hidden && entry.definition !== null);
    if (!card) throw new Error('card expected');
    const setOverride = vi.fn().mockResolvedValue(detail);
    registerCardTableApi({ setOverride } as unknown as ICardTableApi);

    const switching = ref(false);
    const open = ref(false);
    const Root = defineComponent({
      setup() {
        provide(CARD_TABLE_SWITCHING_KEY, switching);

        return () =>
          h(CardTableOverrideDialog, {
            modelValue: open.value,
            'onUpdate:modelValue': (value: boolean) => {
              open.value = value;
            },
            detail,
            card,
            zone,
            currentUserId: 1,
            onUpdated: vi.fn(),
          });
      },
    });
    app = createApp(Root);
    app.component(
      'v-dialog',
      defineComponent({
        props: { modelValue: { type: Boolean, default: false } },
        setup(props, { slots }) {
          return () => (props.modelValue ? h('div', { class: 'dialog-stub' }, slots.default?.()) : null);
        },
      }),
    );
    app.component('v-card', passthrough('div'));
    app.component('v-card-title', passthrough('div'));
    app.component('v-card-text', passthrough('div'));
    app.component('v-card-actions', passthrough('div'));
    app.component('v-alert', passthrough('div'));
    app.component('v-select', VSelectStub);
    app.component('v-textarea', InputStub);
    app.component('v-text-field', InputStub);
    app.component('v-switch', VSelectStub);
    app.component('v-btn', VBtnStub);
    root = document.createElement('div');
    app.mount(root);

    open.value = true;
    await nextTick();
    for (const input of Array.from(root.querySelectorAll('input'))) {
      input.value = '1';
      input.dispatchEvent(new Event('input'));
    }
    await nextTick();
    saveButton()?.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(setOverride).toHaveBeenCalledTimes(1));
    await vi.waitFor(() => expect(root?.querySelector('.dialog-stub')).toBeNull());

    setOverride.mockClear();
    open.value = true;
    await nextTick();
    expect(saveButton()).not.toBeNull();
    switching.value = true;
    saveButton()?.dispatchEvent(new Event('click'));
    await Promise.resolve();
    await nextTick();
    expect(setOverride).not.toHaveBeenCalled();
    expect(root?.querySelector('.dialog-stub')).toBeNull();
  });
});
