import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableRelation } from '@/modules/Cards/CardTable/Enum/CardTableRelation';
import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import CardTableShell from '@/modules/Cards/CardTable/Component/Shell/CardTableShell.vue';

const userState = vi.hoisted(() => ({ isGuest: false, currentUser: { id: 1 } as { id: number } | null }));

vi.mock('@/modules/Core/User/init', async () => {
  const { computed } = await import('vue');

  return {
    useCurrentUser: () => ({
      currentUser: computed(() => userState.currentUser),
      isGuest: computed(() => userState.isGuest),
      userId: computed(() => userState.currentUser?.id ?? null),
    }),
    displayName: (...parts: (string | null | undefined)[]) => parts.filter(Boolean).join(' '),
    useUserCatalog: () => ({
      findPage: vi.fn(async () => ({ items: [], total: 0 })),
      findByLogin: () => undefined,
      resolveByLogin: vi.fn(async () => null),
    }),
  };
});

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn() }),
}));

vi.mock('@/modules/Cards/CardTable/Component/Prepare/CardTablePrepareView.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div', { class: 'prepare-stub' }) }) };
});

vi.mock('@/modules/Cards/CardTable/Component/Board/CardTableBoard.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div', { class: 'board-stub' }) }) };
});

vi.mock('@/modules/Cards/CardTable/Component/Shell/CardTableEditDialog.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div', { class: 'edit-dialog-stub' }) }) };
});

vi.mock('@/modules/Cards/CardTable/Component/Chat/CardTableChatPanel.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    default: defineComponent({
      name: 'ChatPanelStub',
      props: {
        detail: { type: Object, required: true },
        readonly: { type: Boolean, default: false },
        openEntity: { type: Function, default: undefined },
      },
      emits: ['refresh'],
      setup(props, { emit }) {
        return () =>
          renderElement('div', {
            class: 'chat-panel-stub',
            'data-chat-id': String(props.detail.table.chatId),
            'data-readonly': String(props.readonly),
            'data-open-entity': props.openEntity ? 'yes' : 'no',
            onClick: () => emit('refresh'),
          });
      },
    }),
  };
});

let root: HTMLElement | null = null;
let app: App | null = null;

beforeEach(() => {
  userState.isGuest = false;
  userState.currentUser = { id: 1 };
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

function detail(access: CardTableRelation, chatId: number | null, status: TableStatus = 'running'): CardTableDetail {
  return {
    table: {
      id: 5,
      hostId: 1,
      ruleset: 'dki',
      mode: 'commander',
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
    access,
    zones: [],
    links: [],
  };
}

function mountShell(view: CardTableDetail): { refreshCalls: () => number } {
  let refreshCount = 0;
  const mounted = createApp(CardTableShell, {
    detail: view,
    onRefresh: () => {
      refreshCount++;
    },
  });
  app = mounted;
  mounted.component(
    'v-main',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('main', slots.default?.()),
    }),
  );
  mounted.component('v-icon', defineComponent({ setup: () => () => h('span') }));
  mounted.component(
    'v-chip',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('span', slots.default?.()),
    }),
  );
  mounted.component('v-spacer', defineComponent({ setup: () => () => h('span') }));
  mounted.component(
    'v-alert',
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
        (_, { attrs, emit, slots }) =>
        () =>
          h(
            'button',
            {
              class: attrs.class,
              title: attrs.title,
              onClick: () => emit('click'),
            },
            slots.default?.(),
          ),
    }),
  );
  root = document.createElement('div');
  mounted.mount(root);

  return { refreshCalls: () => refreshCount };
}

describe('CardTableShell: кнопка и панель журнала', () => {
  it.each<CardTableRelation>(['open', 'reserved'])('не показывает кнопку и панель для %s', async (access) => {
    mountShell(detail(access, null));
    await nextTick();
    expect(root!.querySelector('.card-table-chat-button')).toBeNull();
    expect(root!.querySelector('.card-table-shell__chat')).toBeNull();
  });

  it('не показывает кнопку гостю даже при access=host', async () => {
    userState.isGuest = true;
    mountShell(detail('host', null));
    await nextTick();
    expect(root!.querySelector('.card-table-chat-button')).toBeNull();
    expect(root!.querySelector('.card-table-shell__chat')).toBeNull();
  });

  it('host/seat видит кнопку при chatId=null; панель монтируется лениво, скрывается и пробрасывает refresh', async () => {
    const { refreshCalls } = mountShell(detail('host', null));
    await nextTick();
    const button = root!.querySelector('.card-table-chat-button');
    expect(button).not.toBeNull();
    expect(button!.getAttribute('title')).toBe(CARD_TABLE_CHAT_LABELS.panelTitle);
    expect(root!.querySelector('.card-table-shell__chat')).toBeNull();
    expect(root!.querySelector('.chat-panel-stub')).toBeNull();

    button!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-table-shell__chat')).not.toBeNull();
    const panel = root!.querySelector('.chat-panel-stub');
    expect(panel?.getAttribute('data-chat-id')).toBe('null');
    expect(panel?.getAttribute('data-readonly')).toBe('false');
    expect(panel?.getAttribute('data-open-entity')).toBe('yes');
    panel!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(refreshCalls()).toBe(1);

    root!.querySelector('.card-table-chat-button')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-table-shell__chat')).toBeNull();

    app?.unmount();
    root?.remove();
    root = null;
    app = null;
    mountShell(detail('seat', 9, 'finished'));
    await nextTick();
    root!.querySelector('.card-table-chat-button')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.chat-panel-stub')?.getAttribute('data-chat-id')).toBe('9');
    expect(root!.querySelector('.chat-panel-stub')?.getAttribute('data-readonly')).toBe('true');
  });
});
