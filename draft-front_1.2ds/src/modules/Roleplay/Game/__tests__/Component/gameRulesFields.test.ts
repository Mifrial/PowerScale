import { createApp, defineComponent, h, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
  fetchSpaces: vi.fn(async () => {}),
  fetchRevisionsMeta: vi.fn(async () => [{ revision: 7, publishedAt: 0, ruleCount: 1 }]),
}));

vi.mock('@/modules/Roleplay/RuleSpace/init', () => ({
  useSpaceCatalog: () => ({
    spaces: {
      value: [
        {
          id: 5,
          code: 'world',
          name: 'World',
          revision: 7,
          osPointsLimit: 12,
          orPointsLimit: 25,
          moneyLimit: 10000,
        },
      ],
    },
    fetchSpaces: mocks.fetchSpaces,
  }),
  useSpaceRevision: () => ({ fetchRevisionsMeta: mocks.fetchRevisionsMeta }),
}));

vi.mock('@/modules/Core/Engine/Composables/useAbortable', () => ({
  useAbortable: () => ({ signal: { value: undefined } }),
}));

import GameRulesFields from '@/modules/Roleplay/Game/Component/Form/GameRulesFields.vue';

const VSelectStub = defineComponent({
  props: {
    modelValue: { type: [Number, String], default: null },
    items: { type: Array, default: () => [] },
  },
  emits: ['update:modelValue'],
  setup(_, { emit }) {
    return () => h('button', { class: 'space-select', onClick: () => emit('update:modelValue', 5) });
  },
});

let app: App | null = null;
let root: HTMLElement | null = null;

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

/** Выбор пространства подставляет код, голову ревизии и лимиты пространства. */
describe('GameRulesFields', () => {
  it('заполняет код, ревизию и лимиты по выбранному пространству', async () => {
    const events: Record<string, unknown[]> = {
      spaceCode: [],
      rulesRevision: [],
      os: [],
      or: [],
      money: [],
    };
    root = document.createElement('div');
    document.body.appendChild(root);
    app = createApp(
      defineComponent({
        render: () =>
          h(GameRulesFields, {
            spaceId: null,
            spaceCode: null,
            rulesRevision: null,
            osPointsLimit: null,
            orPointsLimit: null,
            moneyLimit: null,
            spaceReadonly: false,
            forkMode: true,
            'onUpdate:spaceCode': (value: string | null) => events.spaceCode.push(value),
            'onUpdate:rulesRevision': (value: number | null) => events.rulesRevision.push(value),
            'onUpdate:osPointsLimit': (value: number | null) => events.os.push(value),
            'onUpdate:orPointsLimit': (value: number | null) => events.or.push(value),
            'onUpdate:moneyLimit': (value: number | null) => events.money.push(value),
          }),
      }),
    );
    app.component('v-select', VSelectStub);
    app.mount(root);
    await new Promise((resolve) => setTimeout(resolve));

    root.querySelector<HTMLButtonElement>('.space-select')?.click();
    await new Promise((resolve) => setTimeout(resolve));

    expect(events.spaceCode.at(-1)).toBe('world');
    expect(events.rulesRevision.at(-1)).toBe(7);
    expect(events.os.at(-1)).toBe(12);
    expect(events.or.at(-1)).toBe(25);
    expect(events.money.at(-1)).toBe(10000);
  });
});
