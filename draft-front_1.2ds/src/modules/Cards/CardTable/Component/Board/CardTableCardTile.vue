<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import type { CSSProperties } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardSize } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardSize';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableCardTileField } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardTileField';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import { CardImagePreview } from '@/modules/Cards/CardSet/init';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { CARD_TABLE_COUNTER_CLICK_KEY } from '@/modules/Cards/CardTable/Constant/CardTableCounterClickKey';
import { CARD_TABLE_ARROW_DRAG_KEY } from '@/modules/Cards/CardTable/Constant/CardTableArrowDragKey';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTableCardTileService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCardTileService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';
import CardTableCardMenu from '@/modules/Cards/CardTable/Component/Board/CardTableCardMenu.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zone: CardTableZone;
    card: CardInstanceView;
    currentUserId: number | null;
    size?: CardTableCardSize;
    showMenu?: boolean;
    readonly?: boolean;
  }>(),
  {
    size: 'active',
    showMenu: true,
    readonly: false,
  },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  hover: [card: CardInstanceView, zone: CardTableZone];
  leave: [card: CardInstanceView, zone: CardTableZone];
  dragStart: [card: CardInstanceView, zone: CardTableZone];
}>();

interface CounterChip {
  type: string;
  value: string;
  title: string;
  icon: string | null;
  color: string | null;
}

const failedFileIds = ref<number[]>([]);
const menuOpen = ref(false);
const dragging = ref(false);
const arrowPointerActive = ref(false);
const counterClick = inject(CARD_TABLE_COUNTER_CLICK_KEY, null);
const arrowDrag = inject(CARD_TABLE_ARROW_DRAG_KEY, null);
let suppressClick = false;
const model = computed(() =>
  cardTableCardTileService.getTileModelForZone(props.detail, props.zone, props.card, failedFileIds.value),
);
const actions = computed(() =>
  props.readonly ? [] : cardTableBoardService.getCardActions(props.detail, props.card, props.zone, props.currentUserId),
);
const actionIds = computed(() => new Set(actions.value.map((action) => action.id)));
const canPreview = computed(() => actionIds.value.has('preview'));
const canRotate = computed(() => actionIds.value.has('rotate'));
const canDrag = computed(() =>
  props.readonly ? false : cardTableBoardService.canDragCard(props.detail, props.card, props.zone, props.currentUserId),
);
const canArrow = computed(() => !props.readonly && actionIds.value.has('arrow'));
const style = computed(
  () =>
    ({
      '--tile-width': `${CARD_TABLE_BOARD.tileWidths[props.size]}px`,
      '--tile-min-width': `${CARD_TABLE_BOARD.tileMinWidths[props.size]}px`,
    }) as CSSProperties,
);
const tokenLabel = computed(() => cardTablePresentationService.getTokenLabel());
const destroyLabel = computed(() => cardTablePresentationService.getDestroyMarkerLabel());
const rotateLabel = computed(() => cardTablePresentationService.getCardActionLabel('rotate', props.card));
const counterChips = computed<CounterChip[]>(() => {
  const chips: CounterChip[] = [];
  for (const field of model.value.counterStats) {
    const stored = model.value.counters.find((counter) => counter.type === field.code);
    chips.push({
      type: field.code,
      value: stored ? String(stored.count) : field.text,
      title: `${field.title}: ${stored ? stored.count : field.text}`,
      icon: field.icon,
      color: field.color,
    });
  }
  for (const counter of model.value.counters) {
    if (chips.some((chip) => chip.type === counter.type)) continue;
    const field = model.value.statblock.find((entry) => entry.code === counter.type);
    chips.push({
      type: counter.type,
      value: String(counter.count),
      title: counterTitle(counter),
      icon: field?.icon ?? 'mdi-counter',
      color: field?.color ?? null,
    });
  }

  return chips;
});

watch(
  () => [props.card.definitionId, props.card.overrides] as const,
  () => {
    failedFileIds.value = [];
  },
  { deep: true },
);

function onImageError(fileId: number | null): void {
  if (fileId === null || failedFileIds.value.includes(fileId)) return;
  failedFileIds.value = [...failedFileIds.value, fileId];
}

function onDragStart(event: DragEvent): void {
  if (arrowPointerActive.value) {
    event.preventDefault();

    return;
  }
  dragging.value = true;
  emit('dragStart', props.card, props.zone);
  if (!event.dataTransfer) return;

  if (event.shiftKey && canArrow.value) {
    event.dataTransfer.setData(CARD_TABLE_BOARD.cardArrowMime, String(props.card.id));
    event.dataTransfer.effectAllowed = 'link';

    return;
  }

  if (!canDrag.value) {
    event.preventDefault();

    return;
  }

  event.dataTransfer.setData(CARD_TABLE_BOARD.cardDataMime, String(props.card.id));
  event.dataTransfer.effectAllowed = 'move';
}

function onPointerDown(event: PointerEvent): void {
  if (!event.shiftKey || !canArrow.value || event.button !== 0 || props.readonly) {
    suppressClick = false;

    return;
  }
  event.preventDefault();
  arrowPointerActive.value = true;
  suppressClick = true;
  if (event.currentTarget instanceof HTMLElement) {
    event.currentTarget.setPointerCapture?.(event.pointerId);
  }
  arrowDrag?.start(props.card.id);
}

function onPointerUp(event: PointerEvent): void {
  if (!arrowPointerActive.value) return;
  arrowPointerActive.value = false;
  const pointed =
    typeof document.elementFromPoint === 'function' ? document.elementFromPoint(event.clientX, event.clientY) : null;
  const cardElement = pointed?.closest('[data-card-id]') ?? null;
  const targetId = cardElement instanceof HTMLElement ? Number(cardElement.dataset.cardId) : Number.NaN;
  if (Number.isInteger(targetId) && targetId > 0 && targetId !== props.card.id) {
    arrowDrag?.complete(props.card.id, targetId);
  } else {
    arrowDrag?.cancel();
  }
}

function onPointerCancel(): void {
  if (!arrowPointerActive.value) return;
  arrowPointerActive.value = false;
  arrowDrag?.cancel();
}

function onClickCapture(event: MouseEvent): void {
  if (!suppressClick) return;
  suppressClick = false;
  event.preventDefault();
  event.stopPropagation();
}

function onAction(id: CardTableCardActionId): void {
  emit('action', id, props.card, props.zone);
}

function onCounterClick(type: string): void {
  if (props.readonly) return;
  counterClick?.(props.card, props.zone, type);
}

function onMouseEnter(): void {
  if (dragging.value || !model.value.faceVisible) return;
  emit('hover', props.card, props.zone);
}

function onMouseLeave(): void {
  emit('leave', props.card, props.zone);
}

function onContextMenu(event: MouseEvent): void {
  if (!props.showMenu || props.readonly || actions.value.length === 0) return;
  event.preventDefault();
  menuOpen.value = true;
}

function iconStyle(field: CardTableCardTileField): CSSProperties {
  return field.color ? ({ '--tile-stat-color': field.color } as CSSProperties) : {};
}

function counterTitle(counter: Counter): string {
  return `${cardTablePresentationService.getCounterTypeLabel(props.detail.manifest, counter.type)}: ${counter.count}`;
}
</script>

<template>
  <article
    class="card-tile"
    :class="[
      `card-tile--${props.size}`,
      {
        'card-tile--back': !model.faceVisible,
        'card-tile--readonly': props.readonly,
        'card-tile--rotated': model.rotated && model.faceVisible,
      },
    ]"
    :style="style"
    :data-card-id="props.card.id"
    :draggable="canDrag || canArrow"
    @dragstart="onDragStart"
    @dragend="dragging = false"
    @pointerdown="onPointerDown"
    @pointerup="onPointerUp"
    @pointercancel="onPointerCancel"
    @click.capture="onClickCapture"
    @mouseenter="onMouseEnter"
    @mouseleave="onMouseLeave"
    @contextmenu="onContextMenu"
  >
    <button
      v-if="model.faceVisible"
      type="button"
      class="card-tile__face"
      :aria-label="model.name"
      :title="model.name"
      @click="emit('preview', props.card, props.zone)"
    >
      <span class="card-tile__art">
        <CardImagePreview
          v-if="model.image"
          :file-id="model.image.fileId"
          :summary="model.image.summary"
          :alt="model.name"
          fill
          :fit="model.form === 'image' ? 'contain' : 'cover'"
          @load-error="onImageError"
        />
        <span v-else class="card-tile__placeholder">
          <v-icon icon="mdi-image-off-outline" size="24" />
        </span>
      </span>
      <span class="card-tile__shade" aria-hidden="true" />
      <span class="card-tile__name">
        <i
          v-for="icon in model.typeIcons"
          :key="icon"
          class="mdi card-tile__type-icon"
          :class="icon"
          aria-hidden="true"
        />{{ model.name }}</span
      >
      <span class="card-tile__footer">
        <span class="card-tile__badges">
          <span v-if="model.rotated" class="card-tile__badge" title="Повёрнута">
            <i class="mdi mdi-rotate-right" aria-hidden="true" />
          </span>
          <span v-if="model.isToken" class="card-tile__badge card-tile__badge--token">{{ tokenLabel }}</span>
          <span v-if="model.destroyMarked" class="card-tile__badge card-tile__badge--warning" :title="destroyLabel">
            <i class="mdi mdi-clock-alert-outline" aria-hidden="true" />
          </span>
          <span v-if="model.overrideCount > 0" class="card-tile__badge" :title="`Оверрайдов: ${model.overrideCount}`">
            <i class="mdi mdi-pencil-outline" aria-hidden="true" />{{ model.overrideCount }}
          </span>
        </span>
        <span v-if="model.statblock.length > 0" class="card-tile__statblock">
          <span
            v-for="field in model.statblock"
            :key="field.code"
            class="card-tile__stat"
            :data-field="field.code"
            :title="field.title"
            :style="iconStyle(field)"
          >
            <i v-if="field.icon" class="mdi card-tile__stat-icon" :class="field.icon" aria-hidden="true" />
            <span v-else class="card-tile__stat-title">{{ field.title }}</span>
            <span class="card-tile__stat-value">{{ field.text }}</span>
          </span>
        </span>
      </span>
    </button>
    <div v-else class="card-tile__back">
      <CardTableCardBack :size="props.size" :rotated="model.rotated" />
    </div>

    <span v-if="props.showMenu && actions.length > 0" class="card-tile__menu">
      <CardTableCardMenu v-model="menuOpen" :actions="actions" :disabled="props.readonly" @select="onAction" />
    </span>

    <span v-if="model.faceVisible && (counterChips.length > 0 || canPreview || canRotate)" class="card-tile__center">
      <button
        v-for="chip in counterChips"
        :key="chip.type"
        type="button"
        class="card-tile__counter"
        :title="chip.title"
        @click.stop="onCounterClick(chip.type)"
      >
        <i
          v-if="chip.icon"
          class="mdi card-tile__counter-icon"
          :class="chip.icon"
          :style="chip.color ? { '--tile-counter-color': chip.color } : undefined"
          aria-hidden="true"
        />
        <span>{{ chip.value }}</span>
      </button>
      <span v-if="canPreview || canRotate" class="card-tile__hover-actions">
        <button
          v-if="canPreview"
          type="button"
          class="card-tile__hover-action"
          title="Просмотреть"
          aria-label="Просмотреть"
          @click.stop="emit('preview', props.card, props.zone)"
        >
          <i class="mdi mdi-eye-outline" aria-hidden="true" />
        </button>
        <button
          v-if="canRotate"
          type="button"
          class="card-tile__hover-action"
          :title="rotateLabel"
          :aria-label="rotateLabel"
          @click.stop="onAction('rotate')"
        >
          <i class="mdi mdi-rotate-right" aria-hidden="true" />
        </button>
      </span>
    </span>
  </article>
</template>

<style scoped>
.card-tile {
  position: relative;
  flex: 0 0 auto;
  width: var(--tile-width);
  min-width: var(--tile-min-width);
  aspect-ratio: 63 / 88;
  color: #e7ece8;
}

.card-tile--readonly {
  cursor: default;
}

.card-tile__face {
  position: absolute;
  inset: 0;
  display: block;
  padding: 0;
  overflow: clip;
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: 10px;
  background: #141a17;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.35);
  color: inherit;
  text-align: left;
  cursor: pointer;
  transition:
    transform 0.15s ease,
    border-color 0.15s ease,
    box-shadow 0.15s ease;
}

.card-tile:hover .card-tile__face {
  border-color: rgba(143, 211, 182, 0.65);
  box-shadow:
    0 0 0 1px rgba(143, 211, 182, 0.4),
    0 6px 16px rgba(0, 0, 0, 0.45);
}

.card-tile--rotated .card-tile__face {
  transform: rotate(9deg) scale(0.9);
}

.card-tile__face:focus-visible {
  outline: 2px solid #8fd3b6;
  outline-offset: 2px;
}

.card-tile__art {
  position: absolute;
  inset: 0;
  display: block;
  background: #141a17;
}

.card-tile__art :deep(.card-image-preview) {
  width: 100%;
  height: 100%;
}

.card-tile__placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 100%;
  color: rgba(231, 236, 232, 0.4);
}

.card-tile__shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    180deg,
    rgba(8, 12, 10, 0.82) 0%,
    rgba(8, 12, 10, 0.28) 24%,
    transparent 44%,
    transparent 58%,
    rgba(8, 12, 10, 0.55) 78%,
    rgba(8, 12, 10, 0.9) 100%
  );
  pointer-events: none;
}

.card-tile__name {
  position: absolute;
  top: 0;
  right: 0;
  left: 0;
  padding: 5px 24px 8px 6px;
  font-size: 13px;
  font-weight: 700;
  text-shadow: 0 1px 2px rgba(0, 0, 0, 0.8);
  overflow-wrap: anywhere;
}

.card-tile--compact .card-tile__name {
  padding: 4px 20px 2px 5px;
  font-size: 11px;
}

.card-tile__type-icon {
  margin-right: 3px;
  color: rgba(231, 236, 232, 0.82);
  font-size: 1.15em;
  vertical-align: -0.12em;
}

.card-tile--hand .card-tile__name {
  padding: 3px 16px 4px 4px;
  font-size: 10px;
}

.card-tile__footer {
  position: absolute;
  right: 4px;
  bottom: 4px;
  left: 4px;
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 4px;
}

.card-tile__badges {
  display: flex;
  flex-wrap: wrap;
  gap: 3px;
  align-items: center;
  min-width: 0;
}

.card-tile__badge {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 0 5px;
  border: 1px solid rgba(255, 255, 255, 0.16);
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.45);
  min-height: 16px;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}

.card-tile__badge--token {
  border-color: rgba(143, 211, 182, 0.5);
  color: #b9ecd6;
}

.card-tile__badge--warning {
  border-color: rgba(255, 193, 7, 0.6);
  color: #ffd76a;
}

.card-tile__statblock {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 2px 5px;
  min-width: 0;
  margin-left: auto;
}

.card-tile__stat {
  --tile-stat-color: #c6a15b;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 0 4px;
  border-radius: 6px;
  background: rgba(8, 12, 10, 0.6);
  color: #e7ece8;
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
}

.card-tile--compact .card-tile__stat {
  font-size: 10px;
}

.card-tile--hand .card-tile__stat {
  gap: 2px;
  font-size: 9px;
}

.card-tile__stat-icon {
  color: var(--tile-stat-color);
  font-size: 15px;
}

.card-tile--compact .card-tile__stat-icon {
  font-size: 13px;
}

.card-tile--hand .card-tile__stat-icon {
  font-size: 11px;
}

.card-tile__stat-title {
  color: rgba(231, 236, 232, 0.7);
  font-size: 10px;
  font-weight: 600;
}

.card-tile__stat-value {
  font-size: inherit;
}

.card-tile__back {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.card-tile__back :deep(.card-back) {
  width: 100%;
}

.card-tile__menu {
  position: absolute;
  top: 2px;
  right: 2px;
  z-index: 4;
  border-radius: 999px;
  background: rgba(14, 19, 17, 0.75);
}

.card-tile__center {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: flex;
  flex-wrap: wrap;
  align-content: center;
  align-items: center;
  justify-content: center;
  gap: 5px;
  padding: 22px 6px 18px;
  pointer-events: none;
}

.card-tile__counter {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  border: 1px solid rgba(198, 161, 91, 0.55);
  border-radius: 999px;
  background: rgba(8, 12, 10, 0.78);
  color: #f0d9a8;
  font-size: 11px;
  font-weight: 700;
  pointer-events: auto;
  cursor: pointer;
}

.card-tile__counter:hover {
  border-color: rgba(143, 211, 182, 0.7);
  background: rgba(8, 12, 10, 0.95);
}

.card-tile__counter-icon {
  color: var(--tile-counter-color, #f0d9a8);
  font-size: 14px;
}

.card-tile--hand .card-tile__counter {
  gap: 2px;
  padding: 0 4px;
  font-size: 9px;
}

.card-tile--hand .card-tile__counter-icon {
  font-size: 11px;
}

.card-tile__hover-actions {
  display: none;
  align-items: center;
  gap: 6px;
}

.card-tile:hover .card-tile__hover-actions {
  display: inline-flex;
}

.card-tile__hover-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: 1px solid rgba(255, 255, 255, 0.25);
  border-radius: 50%;
  background: rgba(10, 14, 12, 0.55);
  color: rgba(255, 255, 255, 0.82);
  font-size: 18px;
  pointer-events: auto;
  cursor: pointer;
  backdrop-filter: blur(2px);
}

.card-tile__hover-action:hover {
  background: rgba(10, 14, 12, 0.85);
  color: #fff;
}
</style>
