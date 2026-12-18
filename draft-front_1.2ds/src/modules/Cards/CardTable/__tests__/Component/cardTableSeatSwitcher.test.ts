import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import CardTableSeatSwitcher from '@/modules/Cards/CardTable/Component/Shell/CardTableSeatSwitcher.vue';

function hotDetail(mySeatId: number): CardTableDetail {
  return {
    table: { id: 1, hotSeat: true },
    access: 'host',
    mySeatId,
    seats: [1, 2, 3].map((id, index) => ({
      id,
      position: index + 1,
      userId: 1,
      reservedUserId: null,
      deckId: null,
      isHost: index === 0,
      handCount: 0,
      counters: [],
    })),
  } as unknown as CardTableDetail;
}

const VMenuStub = defineComponent({
  setup(_, { slots }) {
    return () => h('div', { class: 'menu-stub' }, [slots.activator?.({ props: {} }), slots.default?.()]);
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

const VListStub = defineComponent({
  setup(_, { slots }) {
    return () => h('div', { class: 'list-stub' }, slots.default?.());
  },
});

const VListItemStub = defineComponent({
  props: {
    title: { type: String, default: '' },
    active: { type: Boolean, default: false },
  },
  emits: ['click'],
  setup(props, { emit }) {
    return () =>
      h(
        'button',
        {
          'data-active': String(props.active),
          onClick: () => emit('click'),
        },
        props.title,
      );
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

describe('CardTableSeatSwitcher', () => {
  it('показывает активный стул в выпадашке и переключает на выбранный', async () => {
    const onSelect = vi.fn();
    app = createApp(CardTableSeatSwitcher, {
      detail: hotDetail(1),
      activeSeatId: 2,
      switching: true,
      onSelect,
    });
    app.component('v-menu', VMenuStub);
    app.component('v-btn', VBtnStub);
    app.component('v-list', VListStub);
    app.component('v-list-item', VListItemStub);
    root = document.createElement('div');
    app.mount(root);
    await nextTick();

    const trigger = root.querySelector<HTMLElement>('.card-table-seat-switcher');
    expect(trigger?.textContent?.trim()).toBe('Стул 2');
    expect(trigger?.getAttribute('aria-busy')).toBe('true');

    const items = Array.from(root.querySelectorAll<HTMLElement>('.list-stub button'));
    expect(items.map((item) => item.textContent?.trim())).toEqual(['Стул 1', 'Стул 2', 'Стул 3']);
    expect(items.map((item) => item.getAttribute('data-active'))).toEqual(['false', 'true', 'false']);

    items[0]?.dispatchEvent(new Event('click'));
    expect(onSelect).toHaveBeenCalledWith(1);

    items[1]?.dispatchEvent(new Event('click'));
    expect(onSelect).toHaveBeenCalledTimes(1);
  });
});
