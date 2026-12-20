<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableOffer, CardTableOfferClaimKind } from '@/modules/Cards/CardTable/Dto/CardTableOffer';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  currentUserId: number | null;
  busy?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  claim: [offerId: number, kind: CardTableOfferClaimKind];
  resolve: [offerId: number, accept: boolean];
  cancel: [offerId: number];
  cancelAll: [];
}>();

const claimable = computed(() => cardTableViewService.getClaimableOffers(props.detail, props.currentUserId));
const owned = computed(() => cardTableViewService.getOwnedOffers(props.detail, props.currentUserId));
const hasOffers = computed(() => claimable.value.length > 0 || owned.value.length > 0);
const previewOfferId = ref<number | null>(null);
const previewOffer = computed<CardTableOffer | null>(() => {
  if (previewOfferId.value === null) return null;

  return [...claimable.value, ...owned.value].find((offer) => offer.id === previewOfferId.value) ?? null;
});
const previewOpen = computed({
  get: () => previewOffer.value?.card?.definition != null,
  set: (value: boolean) => {
    if (!value) previewOfferId.value = null;
  },
});
const previewDefinition = computed(() => {
  const card = previewOffer.value?.card;
  if (!card?.definition) return null;

  return cardTableOverrideService.applyToDefinition(card.definition, card.overrides, props.detail.manifest);
});

function openPreview(offer: CardTableOffer): void {
  if (!offer.card?.definition) return;
  previewOfferId.value = offer.id;
}

function seatTitle(seatId: number): string {
  const seat = props.detail.seats.find((entry) => entry.id === seatId);

  return seat ? `Стул ${seat.position}` : `Стул #${seatId}`;
}

function targetTitle(offer: CardTableOffer): string {
  return offer.targetSeatId === null ? 'Всем игрокам' : `Только ${seatTitle(offer.targetSeatId)}`;
}

function claimKindTitle(kind: CardTableOfferClaimKind | null): string {
  return kind === 'play' ? 'разыграть' : 'забрать в руку';
}

function canClaim(offer: CardTableOffer): boolean {
  return !props.busy && cardTableViewService.canClaimOffer(props.detail, offer, props.currentUserId);
}

function canResolve(offer: CardTableOffer): boolean {
  return !props.busy && cardTableViewService.canResolveOfferClaim(props.detail, offer, props.currentUserId);
}

function canCancel(offer: CardTableOffer): boolean {
  return !props.busy && cardTableViewService.canCancelOffer(props.detail, offer, props.currentUserId);
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key !== 'Escape' || !previewOpen.value) return;
  event.preventDefault();
  event.stopPropagation();
  previewOfferId.value = null;
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) previewOfferId.value = null;
  },
);

onMounted(() => window.addEventListener('keydown', onKeydown, true));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown, true));
</script>

<template>
  <v-dialog
    :model-value="props.modelValue"
    max-width="900"
    scrollable
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card class="offers">
      <v-card-title class="offers__title">
        <span>Показанные карты</span>
        <span class="offers__title-actions">
          <v-btn
            v-if="owned.length > 0"
            size="small"
            variant="tonal"
            prepend-icon="mdi-eye-off-outline"
            :disabled="props.busy"
            @click="emit('cancelAll')"
          >
            Завершить все показы
          </v-btn>
          <v-btn
            icon="mdi-close"
            size="small"
            variant="text"
            aria-label="Закрыть"
            @click="emit('update:modelValue', false)"
          />
        </span>
      </v-card-title>
      <v-card-text class="offers__body">
        <p v-if="!hasOffers" class="offers__empty">Показов и заявок нет.</p>

        <section v-if="claimable.length > 0" class="offers__section">
          <h3 class="offers__heading">Вам показали</h3>
          <div class="offers__strip">
            <article v-for="offer in claimable" :key="`claim-${offer.id}`" class="offers__item">
              <div class="offers__card">
                <button
                  v-if="offer.card?.definition"
                  type="button"
                  class="offers__card-button"
                  :aria-label="`Открыть карту: ${offer.card.definition.name}`"
                  @click="openPreview(offer)"
                >
                  <CardPreview :definition="offer.card.definition" :manifest="props.detail.manifest" />
                </button>
                <CardTableCardBack v-else size="active" />
              </div>
              <div class="offers__meta">
                <p class="offers__line">От {{ seatTitle(offer.fromSeatId) }} · {{ targetTitle(offer) }}</p>
                <p class="offers__line offers__line--muted">
                  {{ offer.faceUp ? 'в открытую' : 'рубашкой вниз' }}
                </p>
                <p v-if="offer.claim" class="offers__claim">
                  Заявка: {{ claimKindTitle(offer.claim.kind) }} · ждёт подтверждения владельца
                </p>
                <p v-else-if="offer.claimPending" class="offers__claim">Заявка уже оставлена другим игроком.</p>
                <div v-else class="offers__actions">
                  <v-btn
                    size="small"
                    variant="tonal"
                    :disabled="!canClaim(offer)"
                    @click="emit('claim', offer.id, 'take')"
                  >
                    В руку
                  </v-btn>
                  <v-btn
                    size="small"
                    variant="tonal"
                    :disabled="!canClaim(offer)"
                    @click="emit('claim', offer.id, 'play')"
                  >
                    Разыграть
                  </v-btn>
                </div>
              </div>
            </article>
          </div>
        </section>

        <section v-if="owned.length > 0" class="offers__section">
          <h3 class="offers__heading">Ваши показы</h3>
          <div class="offers__strip">
            <article v-for="offer in owned" :key="`own-${offer.id}`" class="offers__item">
              <div class="offers__card">
                <button
                  v-if="offer.card?.definition"
                  type="button"
                  class="offers__card-button"
                  :aria-label="`Открыть карту: ${offer.card.definition.name}`"
                  @click="openPreview(offer)"
                >
                  <CardPreview :definition="offer.card.definition" :manifest="props.detail.manifest" />
                </button>
                <CardTableCardBack v-else size="active" />
              </div>
              <div class="offers__meta">
                <p class="offers__line">{{ targetTitle(offer) }} · {{ offer.faceUp ? 'в открытую' : 'рубашкой' }}</p>
                <p v-if="offer.claim" class="offers__claim">
                  {{ seatTitle(offer.claim.seatId) }} хочет {{ claimKindTitle(offer.claim.kind) }}.
                </p>
                <div class="offers__actions">
                  <template v-if="offer.claim">
                    <v-btn
                      size="small"
                      color="primary"
                      :disabled="!canResolve(offer)"
                      @click="emit('resolve', offer.id, true)"
                    >
                      Подтвердить
                    </v-btn>
                    <v-btn
                      size="small"
                      variant="text"
                      :disabled="!canResolve(offer)"
                      @click="emit('resolve', offer.id, false)"
                    >
                      Отклонить
                    </v-btn>
                  </template>
                  <v-btn size="small" variant="text" :disabled="!canCancel(offer)" @click="emit('cancel', offer.id)">
                    Завершить показ
                  </v-btn>
                </div>
              </div>
            </article>
          </div>
        </section>
      </v-card-text>
    </v-card>
  </v-dialog>
  <Teleport to="body">
    <div
      v-if="previewOpen && previewDefinition"
      class="offers-preview"
      role="dialog"
      aria-label="Просмотр карты"
      @click="previewOfferId = null"
    >
      <div class="offers-preview__card">
        <CardPreview :definition="previewDefinition" :manifest="props.detail.manifest" />
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.offers {
  --offer-card-height: clamp(260px, 46vh, 440px);
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  display: flex;
  flex-direction: column;
  max-height: 88vh;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.offers__title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.offers__title-actions {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.offers__body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  gap: 14px;
  min-height: 0;
  overflow-y: auto;
}

.offers__empty {
  margin: 0;
  color: rgba(231, 236, 232, 0.55);
  font-size: 13px;
}

.offers__section {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.offers__heading {
  margin: 0;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: rgba(231, 236, 232, 0.75);
}

.offers__strip {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  min-width: 0;
  padding: 2px 2px 8px;
  overflow-x: auto;
  overflow-y: hidden;
  overscroll-behavior-x: contain;
}

.offers__item {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  gap: 6px;
  width: calc(var(--offer-card-height) * 63 / 88);
}

.offers__card {
  width: 100%;
  height: var(--offer-card-height);
}

.offers__card :deep(.card-preview) {
  width: 100%;
  max-width: none;
  height: 100%;
}

.offers__card :deep(.card-back) {
  width: 100%;
}

.offers__card-button {
  display: block;
  width: 100%;
  height: 100%;
  padding: 0;
  border: 0;
  border-radius: 10px;
  background: none;
  color: inherit;
  text-align: inherit;
  cursor: zoom-in;
}

.offers__card-button:hover,
.offers__card-button:focus-visible {
  outline: 2px solid rgba(143, 211, 182, 0.6);
  outline-offset: 2px;
}

.offers__meta {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.offers__line {
  margin: 0;
  font-size: 13px;
}

.offers__line--muted {
  color: rgba(231, 236, 232, 0.6);
}

.offers__claim {
  margin: 0;
  color: #ffd7a1;
  font-size: 13px;
}

.offers__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.offers-preview {
  position: fixed;
  inset: 0;
  z-index: 3000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
  background: rgba(8, 11, 10, 0.86);
  cursor: zoom-out;
}

.offers-preview__card {
  width: min(calc(100vw - 32px), calc((100vh - 32px) * 63 / 88));
  aspect-ratio: 63 / 88;
}

.offers-preview__card :deep(.card-preview) {
  width: 100%;
  max-width: none;
  height: 100%;
}
</style>
