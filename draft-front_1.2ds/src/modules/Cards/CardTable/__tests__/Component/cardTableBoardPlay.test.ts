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
import { registerCardTableApi } from '@/modules/Cards/CardTable/init';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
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
    setup: () => () => h(CardTableBoard, { detail: detailRef.value, currentUserId: 1 }),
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
  ['v-icon', 'v-text-field', 'v-select', 'v-checkbox', 'v-progress-circular', 'v-progress-linear'].forEach((name) =>
    mounted.component(name, { render: () => null }),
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

  it('клик по видимой верхней карте стопки открывает preview только с CardPreview', async () => {
    const detail = await mockCardTableApi.getTable(1);
    mountBoard(detail);
    await nextTick();

    const face = root!.querySelector<HTMLElement>('.seat--active .pile .card-tile__face');
    expect(face).not.toBeNull();
    face!.dispatchEvent(new Event('click'));
    await nextTick();

    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();
    expect(root!.querySelector('.dialog-stub .card-tile')).toBeNull();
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
      value: { getData: (type: string) => (type === 'text/card-id' ? '4' : ''), dropEffect: 'none' },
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
    handCard!.dispatchEvent(new Event('mouseleave'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).not.toBeNull();

    handCard!.dispatchEvent(new Event('dragstart'));
    await nextTick();
    expect(root!.querySelector('.card-preview-stub')).toBeNull();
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
});
