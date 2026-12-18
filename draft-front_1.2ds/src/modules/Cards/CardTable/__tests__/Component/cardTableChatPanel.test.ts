import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import CardTableChatPanel from '@/modules/Cards/CardTable/Component/Chat/CardTableChatPanel.vue';

vi.mock('@/modules/Messages/Chat/init', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    ChatThread: defineComponent({
      name: 'ChatThreadStub',
      props: {
        chatId: { type: Number, default: null },
        emptyLabel: { type: String, default: '' },
        readOnly: { type: Boolean, default: false },
        openEntity: { type: Function, default: undefined },
      },
      setup(props) {
        return () =>
          renderElement('div', {
            class: 'chat-thread-stub',
            'data-chat-id': String(props.chatId),
            'data-read-only': String(props.readOnly),
            'data-empty-label': props.emptyLabel,
            'data-open-entity': props.openEntity ? 'yes' : 'no',
          });
      },
    }),
  };
});

let root: HTMLElement | null = null;
let app: App | null = null;

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

function detail(chatId: number | null, status: TableStatus = 'running'): CardTableDetail {
  return {
    table: {
      id: 5,
      hostId: 1,
      ruleset: 'dki',
      mode: 'commander',
      hotSeat: false,
      name: 'Стол',
      status,
      version: 1,
      chatId,
      turnSeatId: null,
      round: 0,
      phase: '',
      createdAt: 1,
      updatedAt: 1,
      counters: [],
    },
    manifest: { code: 'dki', title: 'DKI', modes: [], types: [], tokenTypes: [] },
    seats: [],
    setup: null,
    mySeatId: null,
    access: 'host',
    zones: [],
    links: [],
  };
}

function mountPanel(
  view: CardTableDetail,
  props: { readonly?: boolean; openEntity?: (ref: string) => void } = {},
): { refreshCalls: () => number } {
  let refreshCount = 0;
  const mounted = createApp(CardTableChatPanel, {
    detail: view,
    ...props,
    onRefresh: () => {
      refreshCount++;
    },
  });
  app = mounted;
  mounted.component('v-icon', defineComponent({ setup: () => () => h('span') }));
  mounted.component(
    'v-card',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('div', slots.default?.()),
    }),
  );
  mounted.component(
    'v-card-text',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('div', slots.default?.()),
    }),
  );
  mounted.component(
    'v-btn',
    defineComponent({
      emits: ['click'],
      setup:
        (_, { emit, slots }) =>
        () =>
          h('button', { onClick: () => emit('click') }, slots.default?.()),
    }),
  );
  root = document.createElement('div');
  mounted.mount(root);

  return { refreshCalls: () => refreshCount };
}

describe('CardTableChatPanel', () => {
  it('chatId=null показывает F17-повтор и не монтирует ChatThread', async () => {
    const { refreshCalls } = mountPanel(detail(null));
    await nextTick();
    const rootElement = root!;
    expect(rootElement.querySelector('.card-table-chat-panel__unavailable')).not.toBeNull();
    expect(rootElement.textContent).toContain(CARD_TABLE_CHAT_LABELS.unavailable);
    expect(rootElement.querySelector('.chat-thread-stub')).toBeNull();
    expect(rootElement.querySelector('.card-table-chat-panel__thread')).toBeNull();

    rootElement.querySelector('button')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(refreshCalls()).toBe(1);
    expect(rootElement.querySelector('.chat-thread-stub')).toBeNull();
  });

  it('chatId!=null монтирует ChatThread с подписью, openEntity и read-only по статусу/пропу', async () => {
    const openEntity = vi.fn();
    mountPanel(detail(9), { openEntity });
    await nextTick();
    let thread = root!.querySelector('.chat-thread-stub');
    expect(thread?.getAttribute('data-chat-id')).toBe('9');
    expect(thread?.getAttribute('data-empty-label')).toBe(CARD_TABLE_CHAT_LABELS.empty);
    expect(thread?.getAttribute('data-open-entity')).toBe('yes');
    expect(thread?.getAttribute('data-read-only')).toBe('false');
    app?.unmount();
    root?.remove();

    mountPanel(detail(9, 'finished'));
    await nextTick();
    thread = root!.querySelector('.chat-thread-stub');
    expect(thread?.getAttribute('data-read-only')).toBe('true');
    app?.unmount();
    root?.remove();

    mountPanel(detail(9), { readonly: true });
    await nextTick();
    thread = root!.querySelector('.chat-thread-stub');
    expect(thread?.getAttribute('data-read-only')).toBe('true');
  });
});
