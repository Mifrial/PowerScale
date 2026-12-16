<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableOverrideService } from '@/modules/Cards/CardTable/Service/Instance/cardTableOverrideService';
import { cardTableTokenService } from '@/modules/Cards/CardTable/Service/Instance/cardTableTokenService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';
import CardTableOverrideDialog from '@/modules/Cards/CardTable/Component/Board/CardTableOverrideDialog.vue';
import CardTableCardLinks from '@/modules/Cards/CardTable/Component/Board/CardTableCardLinks.vue';
import CardTableTokenDialog from '@/modules/Cards/CardTable/Component/Board/CardTableTokenDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  zone: CardTableZone;
  card: CardInstanceView;
  currentUserId: number | null;
  dragDisabled?: boolean;
}>();

const emit = defineEmits<{
  rotate: [card: CardInstanceView];
  flip: [card: CardInstanceView];
  transfer: [card: CardInstanceView];
  updated: [detail: CardTableDetail];
}>();

const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
);
const overrideOpen = ref(false);
const tokenDialogOpen = ref(false);
const failedImageIds = ref<number[]>([]);
const canRotate = computed(() =>
  cardTableViewService.canRotate(props.detail, props.card, props.zone, props.currentUserId),
);
const canFlip = computed(() => cardTableViewService.canFlip(props.detail, props.card, props.zone, props.currentUserId));
const canTransfer = computed(() =>
  cardTableViewService.canTransfer(props.detail, props.card, props.zone, props.currentUserId),
);
const canMove = computed(
  () => !props.dragDisabled && cardTableViewService.canMove(props.detail, props.card, props.zone, props.currentUserId),
);
const showFace = computed(() => !props.card.hidden && props.card.definition !== null);
const effectiveDefinition = computed(() =>
  props.card.definition
    ? cardTableOverrideService.applyToDefinition(props.card.definition, props.card.overrides, props.detail.manifest)
    : null,
);
const imageFallbacks = computed(() =>
  showFace.value
    ? cardTableOverrideService.getImageFallbacks(props.card, props.detail.manifest, failedImageIds.value)
    : [],
);
const destroyMarked = computed(() => cardTableTokenService.isDestroyMarked(props.card));
const canEditCounter = computed(
  () => showFace.value && cardTableViewService.canEditCounter(props.detail, 'card', props.card.id, props.currentUserId),
);
const canEditOverrides = computed(
  () =>
    showFace.value && cardTableViewService.canSetOverride(props.detail, props.card, props.zone, props.currentUserId),
);
const canDeleteToken = computed(
  () =>
    showFace.value && cardTableViewService.canDeleteToken(props.detail, props.card, props.zone, props.currentUserId),
);
const canConvertToken = computed(
  () =>
    showFace.value && cardTableViewService.canConvertToken(props.detail, props.card, props.zone, props.currentUserId),
);
const canCopy = computed(
  () =>
    showFace.value &&
    props.card.definitionId !== null &&
    cardTableViewService.canActOnCard(props.detail, props.card, props.zone, props.currentUserId),
);

function onImageError(fileId: number | null): void {
  if (fileId !== null && !failedImageIds.value.includes(fileId)) {
    failedImageIds.value = [...failedImageIds.value, fileId];
  }
}

watch(
  () => [props.card.definitionId, props.card.overrides] as const,
  () => {
    failedImageIds.value = [];
  },
  { deep: true },
);

function onDragStart(event: DragEvent): void {
  if (!canMove.value || !event.dataTransfer) return;
  event.dataTransfer.setData('text/card-id', String(props.card.id));
  event.dataTransfer.effectAllowed = 'move';
}

async function deleteToken(): Promise<void> {
  const request = cardTableCommandService.buildDeleteTokenRequest(props.detail, props.card.id);
  await mutation.run(props.detail.table.id, () => getCardTableApi().deleteToken(request));
}

async function convertToken(): Promise<void> {
  const request = cardTableCommandService.buildConvertTokenRequest(props.detail, props.card.id);
  await mutation.run(props.detail.table.id, () => getCardTableApi().convertToken(request));
}
</script>

<template>
  <div
    class="table-card"
    :data-card-id="props.card.id"
    :class="{ 'table-card--rotated': props.card.rotated && !props.card.hidden }"
    :draggable="canMove"
    @dragstart="onDragStart"
  >
    <v-card v-if="showFace && effectiveDefinition" variant="outlined" class="table-card__face">
      <CardPreview
        :definition="effectiveDefinition"
        :manifest="props.detail.manifest"
        compact
        @image-error="onImageError"
      />
      <div v-if="!props.card.faceUp" class="text-caption text-medium-emphasis px-2 pb-1">Приватная рубашка</div>
      <div v-if="props.card.isToken" class="text-caption px-2 pb-1">
        <v-chip size="x-small" color="primary" variant="tonal">
          {{ cardTablePresentationService.getTokenLabel() }}
        </v-chip>
      </div>
      <div v-if="destroyMarked" class="text-caption px-2 pb-1">
        <v-chip size="x-small" color="warning" variant="tonal">
          {{ cardTablePresentationService.getDestroyMarkerLabel() }}
        </v-chip>
      </div>
      <div v-for="fallback in imageFallbacks" :key="fallback.field" class="text-caption px-2 pb-1">
        <v-chip size="x-small" color="warning" variant="outlined">
          {{ cardTableOverrideService.getImageFallbackLabel(props.card.definition, fallback) }}
        </v-chip>
      </div>
      <div class="d-flex flex-wrap ga-1 px-2 pb-1">
        <v-chip v-for="override in props.card.overrides" :key="override.field" size="x-small" variant="tonal">
          {{ cardTableOverrideService.getOverrideTitle(override.field, props.detail.manifest) }}:
          {{ cardTableOverrideService.formatValue(override.value) }}
          ({{ cardTableOverrideService.getUntilLabel(override.until) }})
        </v-chip>
      </div>
      <div v-if="props.card.counters.length > 0 || canEditCounter" class="px-2 pb-2">
        <CardTableCounterEditor
          :detail="props.detail"
          target-type="card"
          :target-id="props.card.id"
          :counters="props.card.counters"
          :current-user-id="props.currentUserId"
          @updated="emit('updated', $event)"
        />
      </div>
      <CardTableCardLinks
        :detail="props.detail"
        :zone="props.zone"
        :card="props.card"
        :current-user-id="props.currentUserId"
        @updated="emit('updated', $event)"
      />
      <v-alert v-if="mutation.error.value" type="error" density="compact" class="ma-1">
        {{ mutation.error.value }}
        <template #append>
          <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
        </template>
      </v-alert>
    </v-card>
    <CardTableCardBack v-else :rotated="props.card.rotated" compact />
    <div
      v-if="canRotate || canFlip || canTransfer || canEditOverrides || canCopy || canDeleteToken || canConvertToken"
      class="table-card__actions"
    >
      <v-btn
        v-if="canRotate"
        icon="mdi-rotate-right"
        size="x-small"
        variant="text"
        title="Повернуть"
        @click="emit('rotate', props.card)"
      />
      <v-btn
        v-if="canFlip"
        icon="mdi-flip-horizontal"
        size="x-small"
        variant="text"
        :title="props.card.faceUp ? 'Лицом вниз' : 'Лицом вверх'"
        @click="emit('flip', props.card)"
      />
      <v-btn
        v-if="canTransfer"
        icon="mdi-handshake-outline"
        size="x-small"
        variant="text"
        title="Передать"
        @click="emit('transfer', props.card)"
      />
      <v-btn
        v-if="canEditOverrides"
        icon="mdi-pencil-outline"
        size="x-small"
        variant="text"
        title="Оверрайды"
        @click="overrideOpen = true"
      />
      <v-btn
        v-if="canCopy"
        icon="mdi-content-copy"
        size="x-small"
        variant="text"
        title="Создать копию (фишку)"
        @click="tokenDialogOpen = true"
      />
      <v-btn v-if="canConvertToken" size="x-small" variant="text" :disabled="mutation.busy.value" @click="convertToken">
        Превратить в карту
      </v-btn>
      <v-btn
        v-if="canDeleteToken"
        icon="mdi-delete-outline"
        size="x-small"
        variant="text"
        title="Удалить фишку"
        :disabled="mutation.busy.value"
        @click="deleteToken"
      />
    </div>
    <CardTableOverrideDialog
      v-model="overrideOpen"
      :detail="props.detail"
      :card="props.card"
      :zone="props.zone"
      :current-user-id="props.currentUserId"
      @updated="emit('updated', $event)"
    />
    <CardTableTokenDialog
      v-model="tokenDialogOpen"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      :initial-source-instance-id="props.card.id"
      @updated="emit('updated', $event)"
    />
  </div>
</template>

<style scoped>
.table-card {
  display: inline-flex;
  flex-direction: column;
  gap: 2px;
  cursor: grab;
}

.table-card--rotated {
  transform: rotate(90deg);
}

.table-card__face {
  width: 140px;
}

.table-card__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 2px;
}
</style>
