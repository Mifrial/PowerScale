<script setup lang="ts">
import { computed, inject, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { useCardTableBoard } from '@/modules/Cards/CardTable/Composables/useCardTableBoard';
import { CARD_TABLE_REFRESH_KEY } from '@/modules/Cards/CardTable/Constant/CardTableRefreshKey';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { CARD_TABLE_COUNTER_CLICK_KEY } from '@/modules/Cards/CardTable/Constant/CardTableCounterClickKey';
import { CARD_TABLE_ARROW_DRAG_KEY } from '@/modules/Cards/CardTable/Constant/CardTableArrowDragKey';
import { CARD_TABLE_ZONE_PREVIEW_KEY } from '@/modules/Cards/CardTable/Constant/CardTableZonePreviewKey';
import { CARD_TABLE_HAND_PREVIEW_KEY } from '@/modules/Cards/CardTable/Constant/CardTableHandPreviewKey';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import NoticeSnackbar from '@/modules/Core/UI/Component/NoticeSnackbar.vue';
import CardTableActionBar from '@/modules/Cards/CardTable/Component/Board/CardTableActionBar.vue';
import CardTablePlaySurface from '@/modules/Cards/CardTable/Component/Board/CardTablePlaySurface.vue';
import CardTableCardPreviewDialog from '@/modules/Cards/CardTable/Component/Board/CardTableCardPreviewDialog.vue';
import CardTableZoneViewerDialog from '@/modules/Cards/CardTable/Component/Board/CardTableZoneViewerDialog.vue';
import CardTableMoveCardDialog from '@/modules/Cards/CardTable/Component/Board/CardTableMoveCardDialog.vue';
import CardTableCounterDialog from '@/modules/Cards/CardTable/Component/Board/CardTableCounterDialog.vue';
import CardTableTransferDialog from '@/modules/Cards/CardTable/Component/Board/CardTableTransferDialog.vue';
import CardTableTokenDialog from '@/modules/Cards/CardTable/Component/Board/CardTableTokenDialog.vue';
import CardTableOverrideDialog from '@/modules/Cards/CardTable/Component/Board/CardTableOverrideDialog.vue';
import CardTableLinkDialog from '@/modules/Cards/CardTable/Component/Board/CardTableLinkDialog.vue';
import CardTableStackZone from '@/modules/Cards/CardTable/Component/Board/CardTableStackZone.vue';
import CardTableArrowLayer from '@/modules/Cards/CardTable/Component/Board/CardTableArrowLayer.vue';
import CardTableShowHandDialog from '@/modules/Cards/CardTable/Component/Board/CardTableShowHandDialog.vue';
import CardTableOffersDialog from '@/modules/Cards/CardTable/Component/Board/CardTableOffersDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  currentUserId: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const refresh = inject(CARD_TABLE_REFRESH_KEY, null);

const {
  layout,
  mutation,
  isSwitching,
  previewOpen,
  previewCard,
  previewZone,
  previewBack,
  previewPinned,
  openPreview,
  hoverPreview,
  leavePreview,
  closePreview,
  openZonePreview,
  leaveZonePreview,
  viewerZoneId,
  closeViewer,
  moveOpen,
  moveCard,
  moveZone,
  moveTargets,
  moveTitle,
  selectMoveTarget,
  closeMove,
  transferOpen,
  transferTitle,
  transferTargets,
  onTransferTarget,
  tokenOpen,
  tokenSourceId,
  tokenDefinitionId,
  openToken,
  closeToken,
  overrideOpen,
  overrideCard,
  overrideZone,
  closeOverride,
  linkOpen,
  linkCard,
  linkZone,
  linkKind,
  closeLinks,
  counterOpen,
  counterTargetType,
  counterTargetId,
  counterCounters,
  counterTitle,
  counterInitialType,
  counterInitialCount,
  closeCounter,
  onCounter,
  resetOpen,
  resetGraveyardId,
  ownGraveyards,
  openReset,
  confirmReset,
  showHandOpen,
  openShowHand,
  closeShowHand,
  showHand,
  offersOpen,
  openOffers,
  closeOffers,
  claimOffer,
  resolveOfferClaim,
  cancelOffer,
  finishAllOffers,
  saveRound,
  untapMine,
  onCardAction,
  onZoneAction,
  onDrop,
  onDropUnder,
  drawMany,
  popFromStack,
  stackToGraveyard,
  arrows,
  arrowSourceId,
  startArrowDrag,
  completeArrowDrag,
  addArrow,
  completeArrow,
  cancelArrow,
  removeArrow,
} = useCardTableBoard(
  () => props.detail,
  () => props.currentUserId,
  (next) => emit('updated', next),
);

provide(CARD_TABLE_COUNTER_CLICK_KEY, onCounter);
provide(CARD_TABLE_ARROW_DRAG_KEY, {
  start: startArrowDrag,
  complete: completeArrowDrag,
  cancel: cancelArrow,
});
provide(CARD_TABLE_HAND_PREVIEW_KEY, {
  hover: hoverPreview,
  leave: leavePreview,
  dragStart: closePreview,
});
provide(CARD_TABLE_ZONE_PREVIEW_KEY, { hoverBack: openZonePreview, leave: leaveZonePreview });

const surfaceRef = ref<HTMLElement | null>(null);
const handTop = ref<number | null>(null);
let surfaceObserver: ResizeObserver | null = null;

function measureHandTop(): void {
  const surface = surfaceRef.value;
  // Граница превью — верх нижней зоны игрока, а не рука: пустая рука короткая,
  // и превью иначе залезает на стопки и инфоблок стула.
  const boundary =
    surface?.querySelector('[data-card-table-player-zone]') ?? surface?.querySelector('[data-card-table-hand]');
  const top = boundary ? Math.round(boundary.getBoundingClientRect().top) : 0;
  handTop.value = top > 0 ? top : null;
}

watch(previewOpen, (open) => {
  if (open) void nextTick(measureHandTop);
});

onMounted(() => {
  measureHandTop();
  window.addEventListener('resize', measureHandTop);
  if (typeof ResizeObserver !== 'undefined' && surfaceRef.value) {
    surfaceObserver = new ResizeObserver(measureHandTop);
    surfaceObserver.observe(surfaceRef.value);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', measureHandTop);
  surfaceObserver?.disconnect();
  surfaceObserver = null;
});

const surfaceKey = computed(() => (isSwitching.value ? 'switching' : `seat-${props.detail.mySeatId ?? 'none'}`));
const stackOpen = ref(false);
const stackCardCount = computed(() => layout.value.table.stackZones.reduce((total, zone) => total + zone.count, 0));
const readOnlyNoticeOpen = ref(false);

watch(
  () => layout.value.isReadOnly,
  (value) => {
    readOnlyNoticeOpen.value = value;
  },
  { immediate: true },
);

function onConflictRefresh(): void {
  mutation.clearError();
  void refresh?.();
}

function onErrorNotice(value: boolean): void {
  if (!value) mutation.clearError();
}

function onBoardDragOver(event: DragEvent): void {
  if (!isArrowDrag(event)) return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'link';
}

function onBoardDrop(event: DragEvent): void {
  if (!isArrowDrag(event)) return;
  event.preventDefault();
  const fromCardId = Number(event.dataTransfer?.getData(CARD_TABLE_BOARD.cardArrowMime) ?? '');
  if (!Number.isInteger(fromCardId) || fromCardId <= 0) return;
  const pointed =
    typeof document.elementFromPoint === 'function' ? document.elementFromPoint(event.clientX, event.clientY) : null;
  const source = pointed ?? (event.target instanceof Element ? event.target : null);
  const cardElement = source?.closest('[data-card-id]');
  if (!(cardElement instanceof HTMLElement)) return;
  const toCardId = Number(cardElement.dataset.cardId);
  if (!Number.isInteger(toCardId) || toCardId <= 0) return;
  addArrow(fromCardId, toCardId);
}

function onBoardClickCapture(event: MouseEvent): void {
  if (arrowSourceId.value === null) return;
  const cardElement = event.target instanceof Element ? event.target.closest('[data-card-id]') : null;
  if (!(cardElement instanceof HTMLElement)) return;
  const cardId = Number(cardElement.dataset.cardId);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  event.preventDefault();
  event.stopPropagation();
  if (cardId === arrowSourceId.value) {
    cancelArrow();

    return;
  }
  completeArrow(cardId);
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && arrowSourceId.value !== null) cancelArrow();
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

function onTokenDialog(value: boolean): void {
  if (!value) closeToken();
}

function onCancelAllOffers(): void {
  finishAllOffers();
}
</script>

<template>
  <div class="card-table-board" @dragover="onBoardDragOver" @drop="onBoardDrop" @click.capture="onBoardClickCapture">
    <NoticeSnackbar
      v-if="mutation.error.value !== null"
      :model-value="true"
      :text="mutation.error.value"
      color="error"
      :timeout="mutation.canRetry.value ? -1 : 6000"
      @update:model-value="onErrorNotice"
    >
      <template #actions>
        <v-btn
          v-if="mutation.canRetry.value"
          size="small"
          variant="text"
          :disabled="mutation.busy.value"
          @click="mutation.retry"
        >
          Повторить
        </v-btn>
        <v-btn v-else-if="mutation.conflict.value" size="small" variant="text" @click="onConflictRefresh">
          Обновить
        </v-btn>
      </template>
    </NoticeSnackbar>
    <NoticeSnackbar
      v-if="mutation.conflict.value"
      :model-value="true"
      text="Версия стола изменилась, состояние перечитано."
      color="warning"
      :timeout="5000"
      @update:model-value="mutation.conflict.value = $event"
    />
    <NoticeSnackbar
      v-if="readOnlyNoticeOpen"
      v-model="readOnlyNoticeOpen"
      text="Стол завершён — только просмотр."
      color="info"
      :timeout="6000"
    />

    <CardTableActionBar
      v-if="!isSwitching"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      :readonly="layout.isReadOnly"
      :busy="mutation.busy.value"
      :stack-available="layout.table.stackZones.length > 0"
      :stack-count="stackCardCount"
      :stack-open="stackOpen"
      @save-round="saveRound"
      @create-token="openToken()"
      @untap-mine="untapMine"
      @reset-hand="openReset"
      @show-hand="openShowHand"
      @open-offers="openOffers"
      @toggle-stack="stackOpen = !stackOpen"
      @updated="emit('updated', $event)"
    />

    <div class="card-table-board__body">
      <aside v-if="stackOpen" class="card-table-board__drawer" aria-label="Стек стола">
        <div class="card-table-board__drawer-head">
          <span class="card-table-board__drawer-title">Стек</span>
          <v-btn
            icon="mdi-close"
            size="x-small"
            variant="text"
            title="Закрыть стек"
            aria-label="Закрыть стек"
            @click="stackOpen = false"
          />
        </div>
        <div class="card-table-board__drawer-body">
          <CardTableStackZone
            v-for="zone in layout.table.stackZones"
            :key="zone.id"
            :detail="props.detail"
            :zone="zone"
            :current-user-id="props.currentUserId"
            :readonly="layout.isReadOnly"
            @preview="openPreview"
            @action="onCardAction"
            @drop="onDrop"
            @pop="popFromStack"
            @stack-to-graveyard="stackToGraveyard"
            @view="(zone) => onZoneAction('view', zone)"
          />
          <p v-if="layout.table.stackZones.length === 0" class="card-table-board__drawer-empty">Стек пуст</p>
        </div>
      </aside>
      <div ref="surfaceRef" class="card-table-board__surface">
        <CardTablePlaySurface
          :key="surfaceKey"
          :detail="props.detail"
          :layout="layout"
          :current-user-id="props.currentUserId"
          :readonly="layout.isReadOnly"
          @preview="openPreview"
          @action="onCardAction"
          @drop="onDrop"
          @drop-under="onDropUnder"
          @draw-many="(count, zone) => drawMany(zone, count)"
          @zone-action="onZoneAction"
          @pop="popFromStack"
          @stack-to-graveyard="stackToGraveyard"
          @updated="emit('updated', $event)"
        />
      </div>
    </div>

    <CardTableArrowLayer :arrows="arrows" :pending-source-id="arrowSourceId" @remove="removeArrow" />
    <div v-if="arrowSourceId !== null" class="card-table-board__arrow-hint">
      <i class="mdi mdi-arrow-top-right" aria-hidden="true" />
      <span>Выберите карту-цель для стрелки</span>
      <v-btn size="x-small" variant="text" @click="cancelArrow">Отмена</v-btn>
    </div>

    <CardTableCardPreviewDialog
      :model-value="previewOpen"
      :detail="props.detail"
      :card="previewCard"
      :zone="previewZone"
      :back="previewBack"
      :hand-top="handTop"
      :passive="!previewPinned"
      @update:model-value="closePreview"
    />
    <CardTableZoneViewerDialog
      :model-value="viewerZoneId !== null"
      :detail="props.detail"
      :zone-id="viewerZoneId"
      :current-user-id="props.currentUserId"
      @update:model-value="closeViewer"
      @preview="openPreview"
      @action="onCardAction"
      @zone-action="onZoneAction"
    />
    <CardTableMoveCardDialog
      :model-value="moveOpen"
      :detail="props.detail"
      :card="moveCard"
      :zone="moveZone"
      :targets="moveTargets"
      :title="moveTitle"
      @update:model-value="closeMove"
      @select="selectMoveTarget"
    />
    <CardTableTransferDialog
      :model-value="transferOpen"
      :title="transferTitle"
      :targets="transferTargets"
      :hot-seat="props.detail.table.hotSeat"
      @update:model-value="transferOpen = $event"
      @select="onTransferTarget"
    />
    <CardTableTokenDialog
      v-if="tokenOpen"
      :model-value="tokenOpen"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      :initial-source-instance-id="tokenSourceId"
      :initial-definition-id="tokenDefinitionId"
      @update:model-value="onTokenDialog"
      @updated="emit('updated', $event)"
    />
    <CardTableOverrideDialog
      v-if="overrideOpen && overrideCard && overrideZone"
      :model-value="overrideOpen"
      :detail="props.detail"
      :card="overrideCard"
      :zone="overrideZone"
      :current-user-id="props.currentUserId"
      @update:model-value="closeOverride"
      @updated="emit('updated', $event)"
    />
    <CardTableLinkDialog
      v-if="linkOpen && linkCard && linkZone"
      :model-value="linkOpen"
      :detail="props.detail"
      :card="linkCard"
      :zone="linkZone"
      :current-user-id="props.currentUserId"
      :initial-kind="linkKind"
      @update:model-value="closeLinks"
      @updated="emit('updated', $event)"
    />
    <CardTableCounterDialog
      v-if="counterOpen"
      :model-value="counterOpen"
      :detail="props.detail"
      :target-type="counterTargetType"
      :target-id="counterTargetId"
      :counters="counterCounters"
      :current-user-id="props.currentUserId"
      :title="counterTitle"
      :initial-type="counterInitialType"
      :initial-count="counterInitialCount"
      @update:model-value="closeCounter"
      @updated="emit('updated', $event)"
    />
    <CardTableShowHandDialog
      :model-value="showHandOpen"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      :busy="mutation.busy.value"
      @update:model-value="closeShowHand"
      @show="showHand"
    />
    <CardTableOffersDialog
      :model-value="offersOpen"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      :busy="mutation.busy.value"
      @update:model-value="closeOffers"
      @claim="claimOffer"
      @resolve="resolveOfferClaim"
      @cancel="cancelOffer"
      @cancel-all="onCancelAllOffers"
    />

    <v-dialog v-model="resetOpen" max-width="420">
      <v-card class="board-dialog">
        <v-card-title>Сбросить руку в кладбище</v-card-title>
        <v-card-text>
          <v-select
            v-model="resetGraveyardId"
            :items="ownGraveyards"
            item-title="title"
            item-value="id"
            label="Кладбище"
            density="compact"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="resetOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="resetGraveyardId === null" @click="confirmReset">Сбросить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.card-table-board {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 4px;
  height: 100%;
  min-height: 0;
  padding: 4px 6px 6px;
  overflow: hidden;
  color: #e7ece8;
  background:
    radial-gradient(120% 90% at 50% 0%, rgba(68, 96, 84, 0.35), transparent 60%),
    radial-gradient(100% 80% at 50% 100%, rgba(20, 40, 32, 0.55), transparent 55%), #141a17;
}

.card-table-board__body {
  display: flex;
  flex: 1 1 auto;
  gap: 6px;
  min-height: 0;
}

.card-table-board__drawer {
  display: flex;
  flex: 0 0 300px;
  flex-direction: column;
  gap: 6px;
  min-height: 0;
  padding: 6px;
  overflow: auto;
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 12px;
  background: rgba(0, 0, 0, 0.22);
  overscroll-behavior: contain;
}

.card-table-board__drawer-head {
  display: flex;
  align-items: center;
  gap: 6px;
}

.card-table-board__drawer-title {
  flex: 1;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.03em;
  text-transform: uppercase;
}

.card-table-board__drawer-body {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-height: 0;
}

.card-table-board__drawer-empty {
  margin: 0;
  padding: 8px;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.card-table-board__surface {
  display: flex;
  flex: 1 1 auto;
  min-width: 0;
  min-height: 0;
}

.card-table-board__surface > * {
  flex: 1 1 auto;
}

.card-table-board__arrow-hint {
  position: absolute;
  top: 8px;
  left: 50%;
  z-index: 9;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px 4px 2px 10px;
  border: 1px solid rgba(255, 158, 128, 0.55);
  border-radius: 999px;
  background: rgba(20, 26, 23, 0.92);
  color: #ffd7c9;
  font-size: 12px;
  font-weight: 600;
  transform: translateX(-50%);
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.4);
}

.board-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

@media (prefers-reduced-motion: reduce) {
  .card-table-board :deep(*) {
    transition: none !important;
  }
}

@media (max-width: 900px) {
  .card-table-board__drawer {
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    z-index: 12;
    width: min(320px, 85vw);
    flex-basis: auto;
    background: #141a17;
    box-shadow: 8px 0 24px rgba(0, 0, 0, 0.4);
  }
}
</style>
