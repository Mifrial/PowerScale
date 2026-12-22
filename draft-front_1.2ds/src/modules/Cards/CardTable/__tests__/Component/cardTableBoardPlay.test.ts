import { createApp, defineComponent, h, isRef, nextTick, ref, type App, type Ref } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { resetMockRulesets } from '@/modules/Cards/Card/Mock/rulesetStore';
import { resetMockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { registerCardTableApi } from '@/modules/Cards/CardTable/init';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardTableCardSize } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardSize';
import type * as CardSetInitModule from '@/modules/Cards/CardSet/init';
import CardTableBoard from '@/modules/Cards/CardTable/Component/Board/CardTableBoard.vue';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';

vi.mock('@/modules/Cards/CardSet/init', async (importOriginal) => {
  const actual = await importOriginal<typeof CardSetInitModule>();
  const { defineComponent, h: renderElement } = await import('vue');

  return {
    ...actual,
    CardImagePreview: defineComponent({
      name: 'CardImagePreview',
      props: { fileId: { type: Number, default: null }, summary: { type: Object, default: null }, alt: String },
      setup(props) {
        return () =>
          renderElement('div', {
            class: 'image-preview-stub',
            'data-file-id': String(props.fileId ?? ''),
          });
      },
    }),
    CardPreview: defineComponent({
      name: 'CardPreview',
      props: { definition: { type: Object, required: true }, manifest: { type: Object, required: true } },
      setup() {
        return () => renderElement('div', { class: 'card-preview-stub' });
      },
    }),
  };
});

let root: HTMLElement | null = null;
let app: App | null = null;

beforeEach(() => {
  serviceLocator.reset();
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
  registerCardTableApi(mockCardTableApi);
});

afterEach(() => {
  app?.unmount();
  root?.remove();
  app = null;
  root = null;
  Reflect.deleteProperty(document, 'elementFromPoint');
  vi.restoreAllMocks();
});

const passthrough = (tag: string) =>
  defineComponent({
    setup:
      (_, { slots }) =>
      () =>
        h(tag, slots.default?.()),
  });

function mountBoard(view: CardTableDetail | Ref<CardTableDetail>, switching?: Ref<boolean>): void {
  const detailRef = isRef(view) ? view : ref(view);
  const Host = defineComponent({
    setup: () => () =>
      h(CardTableBoard, {
        detail: detailRef.value,
        currentUserId: 1,
        onUpdated: (next: CardTableDetail) => {
          detailRef.value = next;
        },
      }),
  });
  const mounted = createApp(Host);
  app = mounted;
  if (switching) mounted.provide(CARD_TABLE_SWITCHING_KEY, switching);
  mounted.component(
    'v-menu',
    defineComponent({
      props: { modelValue: Boolean },
      setup(props, { slots }) {
        return () =>
          h('div', { class: 'menu-stub', 'data-open': String(props.modelValue) }, [
            slots.activator?.({ props: {} }),
            slots.default?.(),
          ]);
      },
    }),
  );
  mounted.component(
    'v-dialog',
    defineComponent({
      props: { modelValue: Boolean },
      setup(props, { slots }) {
        return () => (props.modelValue ? h('div', { class: 'dialog-stub' }, slots.default?.()) : null);
      },
    }),
  );
  mounted.component(
    'v-alert',
    defineComponent({
      setup:
        (_, { slots }) =>
        () =>
          h('div', [slots.default?.(), slots.append?.()]),
    }),
  );
  mounted.component(
    'v-snackbar',
    defineComponent({
      props: { modelValue: Boolean },
      setup(props, { slots }) {
        return () =>
          props.modelValue ? h('div', { class: 'snackbar-stub' }, [slots.default?.(), slots.actions?.()]) : null;
      },
    }),
  );
  ['v-chip', 'v-spacer', 'v-card', 'v-card-title', 'v-card-text', 'v-card-actions', 'v-btn', 'v-list'].forEach((name) =>
    mounted.component(name, passthrough(name)),
  );
  mounted.component(
    'v-list-item',
    defineComponent({
      props: { title: String, prependIcon: String },
      setup(props, { slots }) {
        return () => h('button', { class: 'list-item-stub', 'data-title': props.title }, slots.default?.());
      },
    }),
  );
  mounted.component(
    'router-link',
    defineComponent({
      props: ['to'],
      setup:
        (_, { slots }) =>
        () =>
          h('a', slots.default?.()),
    }),
  );
  ['v-icon', 'v-select', 'v-checkbox', 'v-progress-circular', 'v-progress-linear'].forEach((name) =>
    mounted.component(name, { render: () => null }),
  );
  mounted.component(
    'v-text-field',
    defineComponent({
      props: { modelValue: { type: [String, Number], default: '' } },
      emits: ['update:modelValue'],
      setup(props, { emit }) {
        return () =>
          h('input', {
            class: 'text-field-stub',
            value: props.modelValue as string | number,
            onInput: (event: Event) => emit('update:modelValue', Number((event.target as HTMLInputElement).value)),
          });
      },
    }),
  );
  root = document.createElement('div');
  document.body.appendChild(root);
  mounted.mount(root);
}

function text(selector: string): string {
  return root?.querySelector(selector)?.textContent?.replace(/\s+/g, ' ').trim() ?? '';
}

function renderBackClass(size: CardTableCardSize): string {
  const host = document.createElement('div');
  const instance = createApp(CardTableCardBack, { size });
  instance.mount(host);
  const className = host.querySelector('.card-back')?.className ?? '';
  instance.unmount();

  return className;
}

function activePile(title: string): HTMLElement {
  const pile = Array.from(root!.querySelectorAll<HTMLElement>('.seat--active .pile')).find((entry) =>
    entry.textContent?.includes(title),
  );
  if (!pile) throw new Error(`Нет стопки ${title}`);

  return pile;
}

function openStackDrawer(): void {
  const button = Array.from(root!.querySelectorAll<HTMLElement>('v-btn')).find((entry) =>
    entry.textContent?.includes('Стек'),
  );
  if (!button) throw new Error('Нет кнопки стека');
  button.dispatchEvent(new Event('click'));
}

function withBattlefield(
  base: CardTableDetail,
  zoneId: number,
  cards: CardInstanceView[],
  links: CardLinkView[] = [],
): CardTableDetail {
  cardTableStore.getZones().push({
    id: zoneId,
    tableId: 1,
    seatId: 1,
    scopeKey: 'seat:1',
    code: 'battlefield',
    position: 50,
  });
  cardTableStore.getInstances().push(
    ...cards.map((card) => ({
      id: card.id,
      zoneId,
      definitionId: card.definitionId,
      sourceInstanceId: card.sourceInstanceId,
      ownerSeatId: card.ownerSeatId,
      controllerSeatId: card.controllerSeatId,
      faceUp: card.faceUp,
      rotated: card.rotated,
      isToken: card.isToken,
      position: card.position,
    })),
  );

  return {
    ...base,
    links,
    zones: [
      ...base.zones,
      {
        ...base.zones[0]!,
        id: zoneId,
        seatId: 1,
        code: 'battlefield',
        title: 'Поле боя',
        scope: 'seat',
        kind: 'battlefield',
        visibility: 'public',
        ownerOnly: false,
        publicFace: false,
        position: 50,
        count: cards.length,
        hidden: false,
        counters: [],
        cards,
      },
    ],
  };
}

describe('CardTableBack variants', () => {
  it.each<[CardTableCardSize, string]>([
    ['active', 'card-back--active'],
    ['compact', 'card-back--compact'],
    ['stack', 'card-back--stack'],
    ['hand', 'card-back--hand'],
  ])('%s рубашка получает свой размерный класс', (size, expected) => {
    expect(renderBackClass(size)).toContain(expected);
  });
});

describe('CardTableBoard: игровая поверхность', () => {
  it('активный стул внизу, оппоненты сверху, нижняя полоса: стопки вокруг руки', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    expect(text('.seat--active .seat-info__label')).toBe('Ваш стул: 1');
    expect(text('.play-surface__opponents .seat-header__label')).toBe('Игрок #2');
    const bottom = root!.querySelector('.seat--active .seat__bottom');
    expect(bottom).not.toBeNull();
    expect(bottom!.querySelector('.seat__corner .pile-shelf--landscape')).not.toBeNull();
    expect(bottom!.querySelectorAll('.seat__corner .pile').length).toBe(2);
    expect(bottom!.querySelector('.seat__hand')).not.toBeNull();
    expect(bottom!.querySelector('.seat__stacks')).not.toBeNull();
    expect(root!.querySelector('.seat--opponent .battlefield__header')).toBeNull();
    expect(root!.querySelector('.seat--opponent .pile-shelf--landscape')).not.toBeNull();
    const opponentBody = root!.querySelector('.seat--opponent .seat__opponent-body');
    expect(opponentBody?.firstElementChild?.classList.contains('seat__piles')).toBe(true);
  });

  it('хот-сит: активный стул подписан «Вы: Стул N», остальные показаны оппонентами', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Хот-сит',
      hotSeat: true,
      seats: [{}, {}, {}],
    });
    const active = created.seats[1]!;
    const detail = await mockCardTableApi.getTable(created.table.id, active.id);
    mountBoard(detail);
    await nextTick();

    expect(text('.seat--active .seat-info__label')).toBe('Вы: Стул 2');
    const opponents = Array.from(root!.querySelectorAll('.play-surface__opponents .seat--opponent')).map((seat) =>
      seat.querySelector('.seat-header__label')?.textContent?.trim(),
    );
    expect(opponents).toEqual(['Стул 1', 'Стул 3']);
  });

  it('плитка лёгкая: статблок только из corner, CardPreview на доске нет', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    expect(root!.querySelector('.card-preview-stub')).toBeNull();
    openStackDrawer();
    await nextTick();
    const stackTile = root!.querySelector('.card-table-board__drawer .card-tile');
    expect(stackTile).not.toBeNull();
    expect(stackTile!.querySelector('[data-field="attack"] .card-tile__stat-value')?.textContent).toBe('2');
    expect(stackTile!.querySelector('[data-field="health"] .card-tile__stat-value')?.textContent).toBe('2');
    expect(stackTile!.querySelector('[data-field="mana_cost"]')).toBeNull();
    expect(stackTile!.querySelector('.card-tile__counter')?.textContent).toContain('1');
    stackTile!.querySelector<HTMLElement>('.card-tile__counter')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.dialog-stub')?.textContent).toContain('Счётчики карты');
  });

  it('стопки: два постоянных слота, остальные зоны переключаются по имени', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const graveyard = detail.zones.find((zone) => zone.kind === 'graveyard')!;
    detail.zones.push({
      ...graveyard,
      id: 999,
      code: 'talents',
      title: 'Таланты 1 тира',
      kind: 'storage',
      position: 10,
      count: 0,
      cards: [],
    });
    mountBoard(detail);
    await nextTick();

    const titles = () =>
      Array.from(root!.querySelectorAll('.seat--active .pile .pile__title')).map((entry) => entry.textContent?.trim());
    expect(titles()).toEqual(['Колода', 'Кладбище']);

    const graveyardPile = activePile('Кладбище');
    expect(graveyardPile.querySelector('.pile__visual .pile__bar')).not.toBeNull();
    expect(graveyardPile.querySelector('.pile__visual .pile__menu-anchor')).not.toBeNull();
    expect(graveyardPile.querySelector('.pile__count')?.textContent?.trim()).toBe('3');
    expect(graveyardPile.querySelector('.pile__bar .pile__title')?.textContent).toBe('Кладбище');

    activePile('Кладбище')
      .querySelector<HTMLElement>('.list-item-stub[data-title^="Таланты"]')!
      .dispatchEvent(new Event('click'));
    await nextTick();

    expect(titles()).toEqual(['Колода', 'Таланты 1 тира']);
    expect(root!.querySelector('.seat--active')?.textContent).not.toContain('Изгнание');
  });

  it('скрытые руки и зоны — рубашки и счётчики без текста «скрыто» на доске', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    expect(root!.querySelectorAll('.seat--opponent .seat__hand-backs .card-back').length).toBe(0);
    expect(root!.querySelector('.seat--opponent .seat-header')?.textContent).toContain('Карт в руке:');
    expect(root!.querySelector('.play-surface')?.textContent).not.toContain('скрыто');
    expect(root!.querySelector('.play-surface')?.textContent).not.toContain('Закрытая зона');
  });

  it('своя рука видна лицом и открывает preview даже при faceUp=false', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const faces = root!.querySelectorAll<HTMLElement>('.seat--active .seat__hand .card-tile__face');
    expect(faces.length).toBe(2);
    expect(root!.querySelector('.seat--active .seat__hand .card-tile__name')).not.toBeNull();
    expect(root!.querySelector('.seat--active .seat__hand .hand__header')).toBeNull();
    expect(root!.querySelector('.seat--active .seat__hand .card-tile__menu .card-menu__anchor')).not.toBeNull();
    expect(root!.querySelector('.seat--active .seat__hand .card-tile__hover-action')).not.toBeNull();
    faces[0]!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();
  });

  it('ПКМ открывает меню карты, «Стрелка» и клик по цели рисуют стрелку', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const handTiles = root!.querySelectorAll<HTMLElement>('.seat--active .seat__hand .card-tile');
    const source = handTiles[0]!;
    const target = handTiles[1]!;
    const context = new MouseEvent('contextmenu', { bubbles: true, cancelable: true });
    source.dispatchEvent(context);
    await nextTick();
    expect(context.defaultPrevented).toBe(true);
    expect(source.querySelector('.menu-stub')?.getAttribute('data-open')).toBe('true');

    source.querySelector<HTMLElement>('.list-item-stub[data-title="Стрелка"]')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-table-board__arrow-hint')).not.toBeNull();

    target.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    await nextTick();
    await nextTick();
    expect(root!.querySelectorAll('.arrow-layer__stroke').length).toBe(1);
    expect(root!.querySelector('.card-table-board__arrow-hint')).not.toBeNull();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await nextTick();
    expect(root!.querySelector('.card-table-board__arrow-hint')).toBeNull();
  });

  it('shift+перетаскивание карты рисует стрелку через pointer-события', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const handTiles = root!.querySelectorAll<HTMLElement>('.seat--active .seat__hand .card-tile');
    const source = handTiles[0]!;
    const target = handTiles[1]!;
    const pointed = vi.fn(() => target);
    Object.defineProperty(document, 'elementFromPoint', { configurable: true, value: pointed });
    source.dispatchEvent(
      new MouseEvent('pointerdown', {
        bubbles: true,
        cancelable: true,
        shiftKey: true,
        button: 0,
        clientX: 10,
        clientY: 10,
      }),
    );
    await nextTick();
    expect(root!.querySelector('.card-table-board__arrow-hint')).not.toBeNull();

    source.dispatchEvent(
      new MouseEvent('pointerup', {
        bubbles: true,
        cancelable: true,
        shiftKey: true,
        button: 0,
        clientX: 20,
        clientY: 20,
      }),
    );
    await nextTick();
    await nextTick();
    expect(pointed).toHaveBeenCalled();
    expect(root!.querySelectorAll('.arrow-layer__stroke').length).toBe(1);
    expect(root!.querySelector('.card-table-board__arrow-hint')).toBeNull();
  });

  it('клик по видимой верхней карте кладбища открывает просмотр зоны', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const face = root!.querySelector<HTMLElement>('.seat--active .pile .card-tile__face');
    expect(face).not.toBeNull();
    face!.dispatchEvent(new Event('click'));
    await nextTick();

    expect(root!.querySelector('.zone-viewer')).not.toBeNull();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();
  });

  it('клик по стопке кладбища открывает просмотр зоны со всеми картами', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    activePile('Кладбище')
      .querySelector<HTMLElement>('.list-item-stub[data-title="Просмотреть зону"]')!
      .dispatchEvent(new Event('click'));
    await nextTick();

    expect(root!.querySelector('.zone-viewer')).not.toBeNull();
    expect(root!.querySelectorAll('.zone-viewer .card-tile').length).toBe(3);
  });

  it('клик по своей колоде берёт верхнюю карту', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const drawTop = vi.spyOn(mockCardTableApi, 'drawTop');
    mountBoard(detail);
    await nextTick();

    expect(activePile('Колода').querySelector('.pile__hover-hint')).not.toBeNull();
    activePile('Колода').querySelector<HTMLElement>('.pile__top--button')!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(drawTop).toHaveBeenCalledTimes(1));
  });

  it('«Взять несколько…» берёт указанное число карт по одной', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const deck = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'deck')!;
    const count = Math.min(2, deck.count);
    expect(count).toBeGreaterThan(0);
    const drawTop = vi.spyOn(mockCardTableApi, 'drawTop');
    mountBoard(detail);
    await nextTick();

    activePile('Колода')
      .querySelector<HTMLElement>('.list-item-stub[data-title="Взять несколько…"]')!
      .dispatchEvent(new Event('click'));
    await nextTick();

    const input = root!.querySelector<HTMLInputElement>('.dialog-stub input');
    expect(input).not.toBeNull();
    input!.value = String(count);
    input!.dispatchEvent(new Event('input'));
    await nextTick();
    const confirm = Array.from(root!.querySelectorAll<HTMLElement>('.dialog-stub v-btn')).find(
      (button) => button.textContent?.trim() === 'Взять',
    );
    expect(confirm).not.toBeUndefined();
    confirm!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.dialog-stub')).toBeNull();

    await vi.waitFor(() => expect(drawTop).toHaveBeenCalledTimes(count));
  });

  it('наведение на колоду показывает рубашку, а взятие открывает вытянутую карту', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const pile = activePile('Колода');
    pile.dispatchEvent(new MouseEvent('mouseenter'));
    await nextTick();
    expect(root!.querySelector('.card-preview-dialog .card-back')).not.toBeNull();
    expect(root!.querySelector('.card-preview-dialog .card-preview-stub')).toBeNull();

    pile.querySelector<HTMLElement>('.pile__top--button')!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(root!.querySelector('.card-preview-dialog .card-preview-stub')).not.toBeNull());
  });

  it('завершённый стол read-only: баннер есть, меню и перетаскивание отключены', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    mountBoard(finished);
    await nextTick();

    expect(text('.card-table-board')).toContain('Стол завершён');
    expect(root!.querySelector('.card-menu__anchor')).toBeNull();
    openStackDrawer();
    await nextTick();
    const tile = root!.querySelector('.card-table-board__drawer .card-tile');
    expect(tile?.getAttribute('draggable')).toBe('false');
  });

  it('switching закрывает открытые диалоги', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const switching = ref(false);
    mountBoard(detail, switching);
    await nextTick();

    activePile('Кладбище')
      .querySelector<HTMLElement>('.list-item-stub[data-title="Просмотреть зону"]')!
      .dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.zone-viewer')).not.toBeNull();

    switching.value = true;
    await nextTick();
    expect(root!.querySelector('.zone-viewer')).toBeNull();
    expect(root!.querySelector('.seat--active')).not.toBeNull();
  });

  it('viewer не оставляет пустой оверлей, если зона пропала из состояния', async () => {
    const detailRef = ref(await mockCardTableApi.getTable(1));
    mountBoard(detailRef);
    await nextTick();

    activePile('Кладбище')
      .querySelector<HTMLElement>('.list-item-stub[data-title="Просмотреть зону"]')!
      .dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.zone-viewer')).not.toBeNull();

    const graveyard = detailRef.value.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    detailRef.value.zones = detailRef.value.zones.filter((zone) => zone.id !== graveyard.id);
    await nextTick();

    expect(root!.querySelector('.zone-viewer')).toBeNull();
    expect(root!.querySelector('.dialog-stub')).toBeNull();
  });

  it.each([5, 6])('хот-сит на %i стульев: все панели оппонентов на месте', async (seats) => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: `Хот-сит ${seats}`,
      hotSeat: true,
      seats: Array.from({ length: seats }, () => ({})),
    });
    const detail = await mockCardTableApi.getTable(created.table.id, created.seats[1]!.id);
    mountBoard(detail);
    await nextTick();

    expect(root!.querySelectorAll('.seat--opponent')).toHaveLength(seats - 1);
    expect(root!.querySelector('.seat--active')).not.toBeNull();
  });

  it('viewer колоды показывает рубашки и количество, а не лица и порядок', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const viewItem = activePile('Колода').querySelector<HTMLElement>('.list-item-stub[data-title="Просмотреть зону"]');
    expect(viewItem).not.toBeNull();
    viewItem!.dispatchEvent(new Event('click'));
    await nextTick();

    expect(root!.querySelector('.zone-viewer')).not.toBeNull();
    expect(text('.zone-viewer__name')).toBe('Колода');
    expect(root!.querySelector('.zone-viewer .card-tile__name')).toBeNull();
    expect(root!.querySelectorAll('.zone-viewer .card-back').length).toBeGreaterThan(0);
  });

  it('меню рубашки не предлагает preview, но даёт переворот', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const zone = detail.zones.find((entry) => entry.seatId === 1 && entry.kind === 'hand')!;
    zone.kind = 'battlefield';
    zone.cards[0]!.faceUp = false;
    mountBoard(detail);
    await nextTick();

    const backTile = root!.querySelector('.seat--active .battlefield--active .card-tile--back');
    expect(backTile).not.toBeNull();
    const titles = Array.from(backTile!.querySelectorAll('.list-item-stub')).map((item) =>
      item.getAttribute('data-title'),
    );
    expect(titles).not.toContain('Просмотреть карту');
    expect(titles).toContain('Лицом вверх');
  });

  it('«Переместить…» открывает диалог допустимых целей', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const topTile = root!.querySelector('.seat--active .seat__hand .card-tile');
    const moveItem = topTile?.querySelector('.list-item-stub[data-title="Переместить…"]');
    expect(moveItem).not.toBeNull();
    moveItem!.dispatchEvent(new Event('click'));
    await nextTick();

    expect(root!.querySelector('.move-dialog')).not.toBeNull();
  });

  it('меню карты: «В кладбище» сразу переносит карту в кладбище', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const moveCard = vi.spyOn(mockCardTableApi, 'moveCard');
    mountBoard(detail);
    await nextTick();

    const tile = root!.querySelector<HTMLElement>('.seat--active .seat__hand .card-tile')!;
    tile.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
    await nextTick();
    const graveyard = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'graveyard')!;
    const item = Array.from(tile.querySelectorAll<HTMLElement>('.list-item-stub')).find(
      (entry) => entry.dataset.title === 'В кладбище',
    );
    expect(item).not.toBeUndefined();
    item!.dispatchEvent(new Event('click'));

    await vi.waitFor(() => expect(moveCard).toHaveBeenCalledTimes(1));
    expect(moveCard.mock.calls[0]![0]).toMatchObject({ targetZoneId: graveyard.id });
  });

  it('меню карты: «В руку» сразу переносит карту в руку', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!.cards[0]!;
    const detail = withBattlefield(base, 996, [{ ...source, id: 9601, zoneId: 996, position: 0 }]);
    const moveCard = vi.spyOn(mockCardTableApi, 'moveCard');
    mountBoard(detail);
    await nextTick();

    const tile = root!.querySelector<HTMLElement>('.seat--active .battlefield .card-tile')!;
    tile.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
    await nextTick();
    const hand = detail.zones.find((zone) => zone.seatId === 1 && zone.kind === 'hand')!;
    const item = Array.from(tile.querySelectorAll<HTMLElement>('.list-item-stub')).find(
      (entry) => entry.dataset.title === 'В руку',
    );
    expect(item).not.toBeUndefined();
    item!.dispatchEvent(new Event('click'));

    await vi.waitFor(() => expect(moveCard).toHaveBeenCalledTimes(1));
    expect(moveCard.mock.calls[0]![0]).toMatchObject({ targetZoneId: hand.id });
  });

  it('drop в руку вызывает moveCard с рассчитанной позицией', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const moveCard = vi.spyOn(mockCardTableApi, 'moveCard');
    mountBoard(detail);
    await nextTick();

    const handDrop = root!.querySelector('.seat--active .hand__cards');
    expect(handDrop).not.toBeNull();
    const over = new Event('dragover', { bubbles: true, cancelable: true });
    Object.defineProperty(over, 'dataTransfer', { value: { dropEffect: 'none' } });
    handDrop!.dispatchEvent(over);
    await nextTick();
    expect(handDrop!.classList.contains('hand__cards--drop')).toBe(true);
    const event = new Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(event, 'dataTransfer', {
      value: { getData: (type: string) => (type === 'text/card-id' ? '2' : ''), dropEffect: 'none' },
    });
    handDrop!.dispatchEvent(event);

    await vi.waitFor(() => expect(moveCard).toHaveBeenCalledTimes(1));
  });

  it('сохранение раунда из поповера вызывает setRound', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const setRound = vi.spyOn(mockCardTableApi, 'setRound');
    mountBoard(detail);
    await nextTick();

    const save = Array.from(root!.querySelectorAll<HTMLElement>('.action-bar__popover v-btn')).find(
      (element) => element.textContent?.trim() === 'Сохранить раунд',
    );
    expect(save).not.toBeUndefined();
    save!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(setRound).toHaveBeenCalledTimes(1));
  });

  it('ошибка мутации показывается в общем блоке доски с повтором', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const drawTop = vi
      .spyOn(mockCardTableApi, 'drawTop')
      .mockRejectedValue(new ActionFailure('CARD_INVALID', 'Нельзя взять карту', { field: 'deckZoneId' }));
    mountBoard(detail);
    await nextTick();

    activePile('Колода').querySelector<HTMLElement>('.pile__top--button')!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(root!.querySelector('.snackbar-stub')?.textContent).toContain('Нельзя взять карту'));
    const retry = Array.from(root!.querySelectorAll<HTMLElement>('.snackbar-stub v-btn')).find(
      (element) => element.textContent?.trim() === 'Повторить',
    );
    expect(retry).not.toBeUndefined();
    retry!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(drawTop).toHaveBeenCalledTimes(2));
  });

  it('SSE-обновление закрывает устаревший preview', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const detailRef = ref(detail);
    mountBoard(detailRef);
    await nextTick();

    openStackDrawer();
    await nextTick();
    const face = root!.querySelector<HTMLElement>('.card-table-board__drawer .card-tile__face');
    face!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();

    detailRef.value = {
      ...detail,
      zones: detail.zones.map((zone) => (zone.kind === 'stack' ? { ...zone, cards: [], count: 0 } : zone)),
    };
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();
  });

  it('рука: hover показывает превью, уход закрывает непринятое, drag скрывает и принятое', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const handCard = root!.querySelector<HTMLElement>('.seat--active .seat__hand .card-tile');
    expect(handCard).not.toBeNull();
    handCard!.dispatchEvent(new Event('mouseenter'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();
    expect(root!.querySelector('.card-preview-dialog')?.classList.contains('card-preview-dialog--passive')).toBe(true);
    const previewCard = root!.querySelector<HTMLElement>('.card-preview-dialog__card');
    expect(previewCard?.style.top).toBe('10px');
    expect(Number.parseInt(previewCard?.style.height ?? '0', 10)).toBeGreaterThan(300);

    handCard!.dispatchEvent(new Event('mouseleave'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();

    handCard!.dispatchEvent(new Event('mouseenter'));
    await nextTick();
    handCard!.querySelector<HTMLElement>('.card-tile__face')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-preview-dialog')?.classList.contains('card-preview-dialog--passive')).toBe(false);
    handCard!.dispatchEvent(new Event('mouseleave'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();

    handCard!.dispatchEvent(new Event('dragstart'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();
  });

  it('превью не залезает на нижнюю зону игрока: граница считается по полосе стула, а не по руке', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const rect = (top: number) =>
      ({ top, bottom: top, left: 0, right: 0, width: 0, height: 0, x: 0, y: top, toJSON: () => ({}) }) as DOMRect;
    root!.querySelector<HTMLElement>('[data-card-table-player-zone]')!.getBoundingClientRect = () => rect(400);
    root!.querySelector<HTMLElement>('[data-card-table-hand]')!.getBoundingClientRect = () => rect(500);

    const handCard = root!.querySelector<HTMLElement>('.seat--active .seat__hand .card-tile')!;
    handCard.dispatchEvent(new Event('mouseenter'));
    await nextTick();

    const previewCard = root!.querySelector<HTMLElement>('.card-preview-dialog__card');
    expect(previewCard).not.toBeNull();
    await vi.waitFor(() => expect(Number.parseInt(previewCard!.style.height, 10)).toBe(380));
  });

  it('попап показа открывается сам, закрывается и переоткрывается кнопкой топбара', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!;
    const target = detail.seats.find((seat) => seat.id !== 1)!;
    const shown = await mockCardTableApi.showHand({
      id: detail.table.id,
      cardIds: [ownHand.cards[0]!.id],
      targetSeatId: target.id,
      faceUp: true,
      expectedVersion: detail.table.version,
    });
    mountBoard(shown);
    await nextTick();

    const offers = () => document.querySelector('.offers');
    expect(offers()).not.toBeNull();

    offers()!.querySelector('v-btn[aria-label="Закрыть"]')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(offers()).toBeNull();

    const topbarButton = Array.from(document.querySelectorAll('v-btn')).find((button) =>
      button.textContent?.includes('Показ'),
    );
    expect(topbarButton).not.toBeUndefined();
    topbarButton!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(offers()).not.toBeNull();
  });

  it('в показе карта открывается полноценно, а показ завершается', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!;
    const target = detail.seats.find((seat) => seat.id !== 1)!;
    const shown = await mockCardTableApi.showHand({
      id: detail.table.id,
      cardIds: [ownHand.cards[0]!.id],
      targetSeatId: target.id,
      faceUp: true,
      expectedVersion: detail.table.version,
    });
    mountBoard(shown);
    await nextTick();

    const offers = document.querySelector('.offers');
    expect(offers).not.toBeNull();
    const cardButtons = offers!.querySelectorAll('.offers__card-button');
    expect(cardButtons).toHaveLength(1);
    const previewsBefore = document.querySelectorAll('.card-preview-stub').length;
    cardButtons[0]!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(document.querySelectorAll('.card-preview-stub')).toHaveLength(previewsBefore + 1);
    expect(document.querySelector('.offers-preview')).not.toBeNull();

    document.querySelector<HTMLElement>('.offers-preview')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(document.querySelector('.offers-preview')).toBeNull();

    const finish = Array.from(offers!.querySelectorAll('v-btn')).find((button) =>
      button.textContent?.includes('Завершить показ'),
    );
    expect(finish).not.toBeUndefined();
    finish!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(document.querySelector('.offers')).toBeNull(), { timeout: 3000 });
  });

  it('кнопка в шапке завершает все показы сразу', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const ownHand = detail.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!;
    const target = detail.seats.find((seat) => seat.id !== 1)!;
    const shown = await mockCardTableApi.showHand({
      id: detail.table.id,
      cardIds: [ownHand.cards[0]!.id, ownHand.cards[1]!.id],
      targetSeatId: target.id,
      faceUp: true,
      expectedVersion: detail.table.version,
    });
    mountBoard(shown);
    await nextTick();

    const offers = document.querySelector('.offers');
    expect(offers).not.toBeNull();
    const finishAll = Array.from(offers!.querySelectorAll('v-btn')).find((button) =>
      button.textContent?.includes('Завершить все показы'),
    );
    expect(finishAll).not.toBeUndefined();
    finishAll!.dispatchEvent(new Event('click'));
    await vi.waitFor(() => expect(document.querySelector('.offers')).toBeNull(), { timeout: 3000 });
  });

  it('в завершённом столе просмотр карты продолжает работать', async () => {
    const detail = await mockCardTableApi.getTable(1);
    const finished = await mockCardTableApi.finishTable({ id: 1, expectedVersion: detail.table.version });
    mountBoard(finished);
    await nextTick();

    openStackDrawer();
    await nextTick();
    const face = root!.querySelector<HTMLElement>('.card-table-board__drawer .card-tile__face');
    expect(face).not.toBeNull();
    face!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();
  });

  it('поле: связанные карты одной зоны дают группу с бейджем и разворотом участников', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards;
    const parent = { ...source[0]!, id: 9001, zoneId: 990, position: 0 };
    const child = { ...source[1]!, id: 9002, zoneId: 990, position: 1 };
    const detail = withBattlefield(
      base,
      990,
      [parent, child],
      [{ id: 9001, parentInstanceId: parent.id, childInstanceId: child.id, kind: 'embed', position: 0 }],
    );
    mountBoard(detail);
    await nextTick();

    const group = root!.querySelector<HTMLElement>('.card-group');
    expect(group).not.toBeNull();
    expect(group!.closest('.battlefield')).not.toBeNull();
    expect(group!.querySelector('.card-group__badge')?.textContent?.trim()).toBe('+1');
    expect(group!.getAttribute('data-group-members')).toBe(String(child.id));
    const grid = group!.parentElement!;
    expect(grid.querySelectorAll(':scope > .card-group .card-tile')).toHaveLength(1);

    group!.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    const expandedGrid = root!.querySelector<HTMLElement>('.battlefield__group-grid')!;
    expect(expandedGrid.querySelectorAll(':scope > .battlefield__member')).toHaveLength(1);
    expect(expandedGrid.querySelectorAll(':scope > .card-group .card-tile')).toHaveLength(1);

    expandedGrid.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.battlefield__group-grid')).toBeNull();

    root!.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    const memberTile = root!.querySelector<HTMLElement>('.battlefield__member .card-tile')!;
    const parentTile = root!.querySelector<HTMLElement>('.card-group .card-tile')!;
    Object.defineProperty(document, 'elementFromPoint', { configurable: true, value: () => parentTile });
    memberTile.dispatchEvent(
      new MouseEvent('pointerdown', {
        bubbles: true,
        cancelable: true,
        shiftKey: true,
        button: 0,
        clientX: 10,
        clientY: 10,
      }),
    );
    await nextTick();
    memberTile.dispatchEvent(
      new MouseEvent('pointerup', {
        bubbles: true,
        cancelable: true,
        shiftKey: true,
        button: 0,
        clientX: 20,
        clientY: 20,
      }),
    );
    await nextTick();
    await nextTick();
    expect(root!.querySelectorAll('.arrow-layer__stroke')).toHaveLength(1);

    root!.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    window.dispatchEvent(new Event('resize'));
    await nextTick();
    await nextTick();
    expect(root!.querySelectorAll('.arrow-layer__stroke')).toHaveLength(1);
  });

  it('поле: группа под стеной развёрнута по умолчанию, но сворачивается вручную', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards;
    const parent = {
      ...source[0]!,
      id: 9001,
      zoneId: 990,
      position: 0,
      definition: source[0]!.definition === null ? null : { ...source[0]!.definition, types: ['wall'], name: 'Стена' },
    };
    const child = { ...source[1]!, id: 9002, zoneId: 990, position: 1 };
    const detail = withBattlefield(
      base,
      990,
      [parent, child],
      [{ id: 9001, parentInstanceId: parent.id, childInstanceId: child.id, kind: 'embed', position: 0 }],
    );
    mountBoard(detail);
    await nextTick();

    const grid = root!.querySelector<HTMLElement>('.battlefield__group-grid');
    expect(grid).not.toBeNull();
    expect(grid!.querySelectorAll(':scope > .battlefield__member')).toHaveLength(1);

    grid!.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(root!.querySelector('.battlefield__group-grid')).toBeNull();
  });

  it('поле: одинаковые токены одной зоны сворачиваются в стопку с количеством', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.flatMap((zone) => zone.cards)[0]!;
    const first = { ...source, id: 9101, zoneId: 991, position: 0, isToken: true };
    const second = { ...source, id: 9102, zoneId: 991, position: 1, isToken: true };
    const detail = withBattlefield(base, 991, [first, second]);
    mountBoard(detail);
    await nextTick();

    const group = root!.querySelector<HTMLElement>('.card-group');
    expect(group).not.toBeNull();
    expect(group!.querySelector('.card-group__badge')?.textContent?.trim()).toBe('×2');
    group!.querySelector<HTMLElement>('.card-group__badge')!.dispatchEvent(new Event('click'));
    await nextTick();
    expect(
      root!.querySelector('.battlefield__group-grid')!.querySelectorAll(':scope > .battlefield__member'),
    ).toHaveLength(1);
  });

  it('перетаскивание стопки токенов в другую зону переносит все её карты', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.flatMap((zone) => zone.cards)[0]!;
    const first = {
      ...source,
      id: 9201,
      zoneId: 992,
      position: 0,
      isToken: true,
      faceUp: true,
      ownerSeatId: 1,
      controllerSeatId: 1,
    };
    const second = { ...first, id: 9202, position: 1 };
    const moveCard = vi.spyOn(mockCardTableApi, 'moveCard');
    mountBoard(withBattlefield(withBattlefield(base, 992, [first, second]), 994, []));
    await nextTick();

    const zones = root!.querySelectorAll('.seat--active .battlefield__cards');
    const target = zones[zones.length - 1]!;
    const over = new Event('dragover', { bubbles: true, cancelable: true });
    Object.defineProperty(over, 'dataTransfer', { value: { dropEffect: 'none' } });
    target.dispatchEvent(over);
    await nextTick();
    const drop = new Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(drop, 'dataTransfer', {
      value: { getData: (type: string) => (type === 'text/card-id' ? String(first.id) : ''), dropEffect: 'none' },
    });
    target.dispatchEvent(drop);

    await vi.waitFor(() => expect(moveCard).toHaveBeenCalledTimes(2));
    expect(moveCard.mock.calls.map((call) => call[0].cardId)).toEqual([first.id, second.id]);
  });

  it('фишка, покидая поле боя, удаляется, а не переносится', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.flatMap((zone) => zone.cards)[0]!;
    const token = {
      ...source,
      id: 9203,
      zoneId: 992,
      position: 0,
      isToken: true,
      faceUp: true,
      ownerSeatId: 1,
      controllerSeatId: 1,
    };
    const moveCard = vi.spyOn(mockCardTableApi, 'moveCard');
    const deleteToken = vi.spyOn(mockCardTableApi, 'deleteToken');
    mountBoard(withBattlefield(base, 992, [token]));
    await nextTick();

    const handDrop = root!.querySelector('.seat--active .hand__cards')!;
    const over = new Event('dragover', { bubbles: true, cancelable: true });
    Object.defineProperty(over, 'dataTransfer', { value: { dropEffect: 'none' } });
    handDrop.dispatchEvent(over);
    await nextTick();
    const drop = new Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(drop, 'dataTransfer', {
      value: { getData: (type: string) => (type === 'text/card-id' ? String(token.id) : ''), dropEffect: 'none' },
    });
    handDrop.dispatchEvent(drop);

    await vi.waitFor(() => expect(deleteToken).toHaveBeenCalledTimes(1));
    expect(moveCard).not.toHaveBeenCalled();
  });

  it('поворот стопки токенов применяется ко всем её экземплярам', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.flatMap((zone) => zone.cards)[0]!;
    const first = { ...source, id: 9301, zoneId: 993, position: 0, isToken: true };
    const second = { ...source, id: 9302, zoneId: 993, position: 1, isToken: true };
    const rotateCard = vi.spyOn(mockCardTableApi, 'rotateCard');
    mountBoard(withBattlefield(base, 993, [first, second]));
    await nextTick();

    const tile = root!.querySelector<HTMLElement>('.card-group .card-tile')!;
    tile.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
    await nextTick();
    const rotate = Array.from(tile.querySelectorAll<HTMLElement>('.list-item-stub')).find(
      (item) => item.dataset.title === 'Повернуть',
    );
    expect(rotate).not.toBeUndefined();
    rotate!.dispatchEvent(new Event('click'));

    await vi.waitFor(() => expect(rotateCard).toHaveBeenCalledTimes(2));
    expect(rotateCard.mock.calls[0]![0]).toMatchObject({ cardId: first.id, rotated: true });
    expect(rotateCard.mock.calls[1]![0]).toMatchObject({ cardId: second.id, rotated: true });
    expect(rotateCard.mock.calls[1]![0].expectedVersion).toBeGreaterThan(rotateCard.mock.calls[0]![0].expectedVersion);
  });

  it('«Создать копию» из меню карты сразу создаёт копию в её поле', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards[0]!;
    const card = { ...source, id: 9201, zoneId: 992, position: 0 };
    const createToken = vi.spyOn(mockCardTableApi, 'createToken');
    mountBoard(withBattlefield(base, 992, [card]));
    await nextTick();

    const tile = root!.querySelector<HTMLElement>('.battlefield .card-tile')!;
    tile.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
    await nextTick();
    const item = tile.querySelector<HTMLElement>('.list-item-stub[data-title="Создать копию (фишку)"]');
    expect(item).not.toBeNull();
    item!.dispatchEvent(new Event('click'));

    await vi.waitFor(() => expect(createToken).toHaveBeenCalledTimes(1));
    expect(createToken.mock.calls[0]![0]).toMatchObject({ sourceInstanceId: card.id, targetZoneId: 992 });
    expect(root!.querySelector('.token-dialog')).toBeNull();
  });

  it('спека героя: пункт меню создаёт фишку из tokens-поля определения', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards[0]!;
    const hero: CardInstanceView = {
      ...source,
      id: 9501,
      zoneId: 995,
      position: 0,
      definition: {
        ...source.definition!,
        types: ['hero'],
        fields: {
          ...source.definition!.fields,
          tokens: [{ definitionId: 2, count: 1, name: 'Скелет-воин' }],
        },
      },
    };
    const createToken = vi.spyOn(mockCardTableApi, 'createToken');
    mountBoard(withBattlefield(base, 995, [hero]));
    await nextTick();

    const tile = root!.querySelector<HTMLElement>('.battlefield .card-tile')!;
    tile.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true }));
    await nextTick();
    const item = tile.querySelector<HTMLElement>('.list-item-stub[data-title="Создать фишку «Скелет-воин» ×1"]');
    expect(item).not.toBeNull();
    item!.dispatchEvent(new Event('click'));

    await vi.waitFor(() => expect(createToken).toHaveBeenCalledTimes(1));
    expect(createToken.mock.calls[0]![0]).toMatchObject({ definitionId: 2, targetZoneId: 995 });
  });

  it('сброс карты в центр другой карты кладёт её под неё', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards;
    const parent = { ...source[0]!, id: 9401, zoneId: 994, position: 0 };
    const child = { ...source[1]!, id: 9402, zoneId: 994, position: 1 };
    const linkCard = vi.spyOn(mockCardTableApi, 'linkCard');
    mountBoard(withBattlefield(base, 994, [parent, child]));
    await nextTick();

    const tiles = root!.querySelectorAll<HTMLElement>('.battlefield .card-tile');
    expect(tiles).toHaveLength(2);
    const target = tiles[0]!;
    target.getBoundingClientRect = () =>
      ({
        top: 0,
        left: 0,
        width: 100,
        height: 100,
        bottom: 100,
        right: 100,
        x: 0,
        y: 0,
        toJSON: () => ({}),
      }) as DOMRect;
    const over = new MouseEvent('dragover', { bubbles: true, cancelable: true, clientX: 50, clientY: 50 });
    Object.defineProperty(over, 'dataTransfer', { value: { types: [], dropEffect: 'none' } });
    target.dispatchEvent(over);
    await nextTick();
    expect(target.classList.contains('battlefield__slot--under')).toBe(true);

    const drop = new Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(drop, 'dataTransfer', {
      value: {
        types: [],
        dropEffect: 'none',
        getData: (type: string) => (type === 'text/card-id' ? String(child.id) : ''),
      },
    });
    target.dispatchEvent(drop);

    await vi.waitFor(() => expect(linkCard).toHaveBeenCalledTimes(1));
    expect(linkCard.mock.calls[0]![0]).toMatchObject({
      parentInstanceId: parent.id,
      childInstanceId: child.id,
      kind: 'embed',
    });
  });

  it('подложка развёрнутой группы занимает колонки по числу карт, а не всю строку', async () => {
    const base = await mockCardTableApi.getTable(1);
    const source = base.zones.find((zone) => zone.seatId === 1 && zone.code === 'hand')!.cards;
    const parent = { ...source[0]!, id: 9501, zoneId: 995, position: 0 };
    const child = { ...source[1]!, id: 9502, zoneId: 995, position: 1 };
    mountBoard(
      withBattlefield(
        base,
        995,
        [parent, child],
        [{ id: 9501, parentInstanceId: parent.id, childInstanceId: child.id, kind: 'embed', position: 0 }],
      ),
    );
    await nextTick();

    root!.querySelector<HTMLElement>('.card-group__toggle')!.dispatchEvent(new Event('click'));
    await nextTick();
    const group = root!.querySelector<HTMLElement>('.battlefield__group')!;
    const cards = group.closest<HTMLElement>('.battlefield__cards')!;
    Object.defineProperty(cards, 'clientWidth', { configurable: true, value: 500 });
    window.dispatchEvent(new Event('resize'));
    await nextTick();

    expect(root!.querySelector<HTMLElement>('.battlefield__group')!.style.gridColumn).toBe('span 2');
    expect(root!.querySelector<HTMLElement>('.battlefield__group')!.style.getPropertyValue('--group-columns')).toBe(
      '2',
    );
  });
});
