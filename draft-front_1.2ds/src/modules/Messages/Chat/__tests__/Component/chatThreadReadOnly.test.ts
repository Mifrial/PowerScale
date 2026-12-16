import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ChatThread from '@/modules/Messages/Chat/Component/ChatThread.vue';

const mockState = vi.hoisted(() => ({
  store: {
    chats: [
      {
        id: 9,
        type: 'card_table',
        name: 'Стол',
        visibility: 'public',
        members: [],
      },
    ],
    chatsError: '',
    chatError: '',
    sending: false,
    actionError: '',
    fetchChats: vi.fn(async () => {}),
    loadChat: vi.fn(async () => {}),
    startSync: vi.fn(),
    stopSync: vi.fn(),
    sendMessage: vi.fn(async () => true),
  },
}));

vi.mock('@/modules/Messages/Chat/Store/chat', () => ({
  useChatStore: () => mockState.store,
}));

vi.mock('@/modules/Messages/Chat/Composables/usePermissions', () => ({
  usePermissions: () => ({ canWriteEmbedded: () => true }),
}));

vi.mock('@/modules/Messages/Chat/Composables/useChatUsers', () => ({
  useChatUsers: () => ({ ensureUsers: vi.fn(async () => {}) }),
}));

vi.mock('@/modules/Messages/Chat/Composables/useChatVisibilityOptions', async () => {
  const { computed } = await import('vue');

  return {
    useChatVisibilityOptions: () => ({
      allowVisibility: computed(() => false),
      roleOptions: computed(() => []),
      userOptions: computed(() => []),
    }),
  };
});

vi.mock('@/modules/Messages/Chat/Component/ChatMessageList.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div', { class: 'list-stub' }) }) };
});

vi.mock('@/modules/Messages/Chat/Component/ChatInput.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    default: defineComponent({
      name: 'ChatInputStub',
      props: {
        disabled: { type: Boolean, default: false },
        send: { type: Function, required: true },
      },
      setup(props) {
        return () =>
          renderElement('div', { class: 'chat-input-stub', 'data-disabled': String(props.disabled) }, [
            renderElement(
              'button',
              {
                class: 'chat-send-probe',
                onClick: () => {
                  void props.send('text', []);
                },
              },
              'send',
            ),
          ]);
      },
    }),
  };
});

vi.mock('@/modules/Messages/Chat/Component/ChatSyncStatusBanner.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div') }) };
});

vi.mock('@/modules/Messages/Chat/Component/ChatReadAckBanner.vue', async () => {
  const { defineComponent, h: renderElement } = await import('vue');

  return { default: defineComponent({ setup: () => () => renderElement('div') }) };
});

let root: HTMLElement | null = null;
let app: App | null = null;

beforeEach(() => {
  mockState.store.fetchChats.mockClear();
  mockState.store.loadChat.mockClear();
  mockState.store.startSync.mockClear();
  mockState.store.stopSync.mockClear();
  mockState.store.sendMessage.mockClear();
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
});

async function flush(): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await nextTick();
}

function mountThread(readOnly: boolean): void {
  const mounted = createApp(ChatThread, { chatId: 9, readOnly });
  app = mounted;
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
  root = document.createElement('div');
  mounted.mount(root);
}

describe('ChatThread readOnly', () => {
  it('в архиве блокирует отправку, показывает подпись и останавливает sync при размонтировании', async () => {
    mountThread(true);
    await flush();
    expect(mockState.store.startSync).toHaveBeenCalledTimes(1);
    expect(root!.querySelector('.chat-input-stub')?.getAttribute('data-disabled')).toBe('true');
    expect(root!.textContent).toContain('Чат доступен только для чтения');
    root!.querySelector('.chat-send-probe')!.dispatchEvent(new Event('click'));
    await flush();
    expect(mockState.store.sendMessage).not.toHaveBeenCalled();

    app?.unmount();
    root?.remove();
    app = null;
    root = null;
    expect(mockState.store.stopSync).toHaveBeenCalledTimes(1);
  });

  it('без readOnly отправляет сообщение и не показывает подпись архива', async () => {
    mountThread(false);
    await flush();
    expect(root!.querySelector('.chat-input-stub')?.getAttribute('data-disabled')).toBe('false');
    expect(root!.textContent).not.toContain('Чат доступен только для чтения');
    root!.querySelector('.chat-send-probe')!.dispatchEvent(new Event('click'));
    await flush();
    expect(mockState.store.sendMessage).toHaveBeenCalledWith('text', [], 9, undefined, undefined, undefined);
  });
});
