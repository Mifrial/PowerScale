import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import CardTableActionBar from '@/modules/Cards/CardTable/Component/Board/CardTableActionBar.vue';

vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    default: defineComponent({
      props: {
        detail: { type: Object, required: true },
        targetType: { type: String, required: true },
        targetId: { type: Number, required: true },
        counters: { type: Array, required: true },
        currentUserId: { type: Number, default: null },
      },
      setup(props) {
        return () =>
          renderElement('div', {
            class: 'counter-editor-stub',
            'data-target': props.targetType,
            'data-id': String(props.targetId),
            'data-counters': JSON.stringify(props.counters),
          });
      },
    }),
  };
});

let root: HTMLElement | null = null;
let app: App | null = null;

beforeEach(() => {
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

function mountActionBar(view: Awaited<ReturnType<typeof mockCardTableApi.getTable>>): void {
  const mounted = createApp(CardTableActionBar, { detail: view, currentUserId: 1 });
  app = mounted;
  mounted.component(
    'v-menu',
    defineComponent({
      setup(_, { slots }) {
        return () => h('div', { class: 'menu-stub' }, [slots.activator?.({ props: {} }), slots.default?.()]);
      },
    }),
  );
  const passthrough = (tag: string) =>
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h(tag, slots.default?.()),
    });
  [
    'v-card',
    'v-card-title',
    'v-card-text',
    'v-card-actions',
    'v-list',
    'v-list-item',
    'v-chip',
    'v-btn',
    'v-spacer',
  ].forEach((name) => mounted.component(name, passthrough(name)));
  ['v-text-field', 'v-select', 'v-icon', 'router-link'].forEach((name) =>
    mounted.component(name, { render: () => null }),
  );
  root = document.createElement('div');
  mounted.mount(root);
}

describe('CardTableActionBar table counters', () => {
  it('рендерит счётчики стола в поповере с target-type=table для занявшего стул', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountActionBar(detail);
    await nextTick();

    const editor = root!.querySelector('.counter-editor-stub');
    expect(editor).not.toBeNull();
    expect(editor?.getAttribute('data-target')).toBe('table');
    expect(editor?.getAttribute('data-id')).toBe(String(detail.table.id));
    expect(JSON.parse(editor!.getAttribute('data-counters') ?? '[]')).toEqual(detail.table.counters);
  });

  it('не показывает редактор счётчиков стола завершённого стола без счётчиков', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    const withoutCounters = {
      ...finished,
      table: { ...finished.table, counters: [] },
    };
    mountActionBar(withoutCounters);
    await nextTick();

    expect(root!.querySelector('.counter-editor-stub')).toBeNull();
  });

  it('переносит панель действий в слот топбара, когда слот есть в документе', async () => {
    const target = document.createElement('div');
    target.id = 'card-table-topbar-actions';
    document.body.appendChild(target);
    try {
      const detail = await mockCardTableApi.getTable(1);
      mountActionBar(detail);
      await nextTick();

      expect(target.querySelector('.action-bar')).not.toBeNull();
      expect(root!.querySelector('.action-bar')).toBeNull();
    } finally {
      target.remove();
    }
  });
});
