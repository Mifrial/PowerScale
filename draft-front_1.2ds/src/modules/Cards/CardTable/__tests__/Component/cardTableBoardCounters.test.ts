import { createApp, nextTick, type App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import CardTableBoard from '@/modules/Cards/CardTable/Component/Board/CardTableBoard.vue';

vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableZone.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableStackZone.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableTransferDialog.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableTurnPicker.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableProgressBar.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableSeatCountersPanel.vue', () => ({
  default: { render: () => null },
}));
vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableTokenDialog.vue', () => ({
  default: { render: () => null },
}));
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

const stubComponents = [
  'v-alert',
  'v-btn',
  'v-chip',
  'v-spacer',
  'v-dialog',
  'v-card',
  'v-card-title',
  'v-card-text',
  'v-card-actions',
  'v-select',
];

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

describe('CardTableBoard table counters', () => {
  it('рендерит счётчики стола с target-type=table для занявшего стул', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const mounted = createApp(CardTableBoard, { detail, currentUserId: 1 });
    app = mounted;
    stubComponents.forEach((name) => mounted.component(name, { render: () => null }));
    root = document.createElement('div');
    mounted.mount(root);
    await nextTick();

    const section = root.querySelector('.table-counters');
    expect(section).not.toBeNull();
    const editor = section!.querySelector('.counter-editor-stub');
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
    const mounted = createApp(CardTableBoard, { detail: withoutCounters, currentUserId: 1 });
    app = mounted;
    stubComponents.forEach((name) => mounted.component(name, { render: () => null }));
    root = document.createElement('div');
    mounted.mount(root);
    await nextTick();

    expect(root.querySelector('.table-counters')).toBeNull();
  });
});
