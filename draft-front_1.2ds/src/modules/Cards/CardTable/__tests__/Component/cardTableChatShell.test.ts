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
  const users = [{ id: 1, name: 'Иван', surname: 'Петров', login: 'ivan' }];

  return {
    useCurrentUser: () => ({
      currentUser: computed(() => userState.currentUser),
      isGuest: computed(() => userState.isGuest),
      userId: computed(() => userState.currentUser?.id ?? null),
    }),
    displayName: (name?: string, surname?: string, login?: string) =>
      [name, surname].filter(Boolean).join(' ') || login || '',
    useUserCatalog: () => ({
      users: computed(() => users),
      ensureUsers: vi.fn(async () => {}),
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

vi.mock('@/modules/Cards/CardTable/Component/Shell/CardTableJournalNotifier.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    default: defineComponent({
      name: 'JournalNotifierStub',
      props: { chatId: { type: Number, default: null }, paused: { type: Boolean, default: false } },
      emits: ['open'],
      setup: () => () => renderElement('div', { class: 'journal-notifier-stub' }),
    }),
  };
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
    access,
    zones: [],
    links: [],
  };
}

function mountShell(view: CardTableDetail, extraProps: Record<string, unknown> = {}): { refreshCalls: () => number } {
  let refreshCount = 0;
  const mounted = createApp(CardTableShell, {
    detail: view,
    ...extraProps,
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

  it('running: шапка без служебных чипов, ход подписан именем игрока', async () => {
    const view = detail('host', null, 'running');
    view.table.hotSeat = true;
    view.table.turnSeatId = 7;
    view.mySeatId = 7;
    view.seats = [
      {
        id: 7,
        position: 1,
        userId: 1,
        reservedUserId: null,
        deckId: null,
        isHost: true,
        handCount: 4,
        counters: [],
      },
      {
        id: 8,
        position: 2,
        userId: 2,
        reservedUserId: null,
        deckId: null,
        isHost: false,
        handCount: 3,
        counters: [],
      },
    ];
    mountShell(view);
    await nextTick();

    const text = root!.textContent ?? '';
    expect(text).toContain('Ход: Иван Петров (Стул 1)');
    expect(text).toContain('Передать ход…');
    expect(text).not.toContain('Синхронизация активна');
    expect(text).not.toContain('Хот-сит');
    expect(text).not.toContain('Вы: Стул');
    expect(text).not.toContain('версия');
  });

  it('чип синхронизации показывается только при потере связи', async () => {
    mountShell(detail('host', null, 'running'), { syncHealth: { status: 'ok', lastError: null } });
    await nextTick();
    expect(root!.textContent).not.toContain('Нет соединения');
    expect(root!.textContent).not.toContain('Синхронизация активна');

    app?.unmount();
    root?.remove();
    app = null;
    root = null;
    mountShell(detail('host', null, 'running'), { syncHealth: { status: 'offline', lastError: 'Обрыв' } });
    await nextTick();
    expect(root!.textContent).toContain('Нет соединения');
  });

  describe('CardTableShell: завершение стола', () => {
    it('хост видит кнопку «Завершить стол» в running; для seat она скрыта', async () => {
      mountShell(detail('host', null, 'running'));
      await nextTick();
      expect(root!.querySelector('[aria-label="Завершить стол"]')).not.toBeNull();

      app?.unmount();
      root?.remove();
      root = null;
      app = null;
      mountShell(detail('seat', null, 'running'));
      await nextTick();
      expect(root!.querySelector('[aria-label="Завершить стол"]')).toBeNull();
    });

    it('кнопка завершения открывает подтверждение', async () => {
      mountShell(detail('host', null, 'running'));
      await nextTick();

      expect(root!.textContent).not.toContain('Завершить стол?');
      root!.querySelector<HTMLElement>('[aria-label="Завершить стол"]')!.dispatchEvent(new Event('click'));
      await nextTick();
      expect(root!.textContent).toContain('Завершить стол?');
    });
  });

  describe('CardTableShell: полноэкранный режим', () => {
    afterEach(() => {
      document.documentElement.classList.remove('card-table-session-active');
      Reflect.deleteProperty(document.documentElement, 'requestFullscreen');
    });

    it('running вешает html-класс блокировки прокрутки, unmount его снимает', async () => {
      mountShell(detail('host', null, 'running'));
      await nextTick();
      expect(document.documentElement.classList.contains('card-table-session-active')).toBe(true);

      app?.unmount();
      root?.remove();
      app = null;
      root = null;
      expect(document.documentElement.classList.contains('card-table-session-active')).toBe(false);
    });

    it('preparing не трогает html-класс', async () => {
      mountShell(detail('host', null, 'preparing'));
      await nextTick();
      expect(document.documentElement.classList.contains('card-table-session-active')).toBe(false);
    });

    it('кнопка «На весь экран» запрашивает fullscreen и переключает подпись', async () => {
      const request = vi.fn().mockResolvedValue(undefined);
      Object.defineProperty(document.documentElement, 'requestFullscreen', {
        configurable: true,
        value: request,
      });
      mountShell(detail('host', null, 'running'));
      await nextTick();
      const button = root!.querySelector('[title="На весь экран"]');
      expect(button).not.toBeNull();
      button!.dispatchEvent(new Event('click'));
      await nextTick();
      expect(request).toHaveBeenCalledTimes(1);
      expect(root!.querySelector('[title="Выйти из полноэкранного режима"]')).not.toBeNull();
    });
  });
});
