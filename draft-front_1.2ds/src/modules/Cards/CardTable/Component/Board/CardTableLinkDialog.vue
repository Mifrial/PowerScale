<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  card: CardInstanceView;
  zone: CardTableZone;
  currentUserId: number | null;
  initialKind?: CardLinkKind;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  updated: [detail: CardTableDetail];
}>();

const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
);
const kind = ref<CardLinkKind>('attach');
const targetId = ref<number | null>(null);
const positionText = ref('');
const kindOptions = computed(() => [
  { value: 'attach' as const, title: cardTableLinkService.getKindLabel('attach') },
  { value: 'embed' as const, title: cardTableLinkService.getKindLabel('embed') },
]);
const targetOptions = computed(() =>
  cardTableLinkService.getLinkTargetOptions(props.detail, props.card.id, kind.value, props.currentUserId),
);
const links = computed(() => cardTableLinkService.getVisibleLinksForCard(props.detail, props.card.id));

function canUnlinkLink(link: CardLinkView): boolean {
  return cardTableLinkService.canUnlink(props.detail, link, props.currentUserId);
}

function cardTitle(cardId: number): string {
  for (const zone of props.detail.zones) {
    const card = zone.cards.find((entry) => entry.id === cardId);
    if (card) return cardTableLinkService.getCardTitle(card);
  }

  return `Карта #${cardId}`;
}

function directionLabel(parentInstanceId: number, childInstanceId: number): string {
  const parent =
    parentInstanceId === props.card.id ? cardTableLinkService.getCardTitle(props.card) : cardTitle(parentInstanceId);
  const child =
    childInstanceId === props.card.id ? cardTableLinkService.getCardTitle(props.card) : cardTitle(childInstanceId);

  return `${parent} → ${child}`;
}

async function createLink(): Promise<void> {
  if (targetId.value === null) return;
  let position: number | null = null;
  if (positionText.value.trim() !== '') {
    const parsed = Number(positionText.value);
    if (!Number.isInteger(parsed) || parsed < 0 || parsed > CARD_TABLE_LIMITS.maxCounterCount) {
      mutation.error.value = 'Некорректная позиция связи';
      mutation.conflict.value = false;

      return;
    }

    position = parsed;
  }

  const request = cardTableCommandService.buildLinkRequest(
    props.detail,
    props.card.id,
    targetId.value,
    kind.value,
    position,
  );
  await mutation.run(props.detail.table.id, () => getCardTableApi().linkCard(request));
  if (!mutation.error.value) emit('update:modelValue', false);
}

async function unlink(linkId: number): Promise<void> {
  const request = cardTableCommandService.buildUnlinkRequest(props.detail, linkId);
  await mutation.run(props.detail.table.id, () => getCardTableApi().unlinkCard(request));
  if (!mutation.error.value) emit('update:modelValue', false);
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    kind.value = props.initialKind ?? 'attach';
    targetId.value = null;
    positionText.value = '';
    mutation.clearError();
  },
);

watch(kind, () => {
  targetId.value = null;
});
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="520" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Связи карты</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <div v-if="links.length > 0" class="d-flex flex-column ga-1">
          <div v-for="link in links" :key="link.id" class="d-flex align-center ga-2">
            <v-chip size="small" variant="tonal">
              {{ cardTableLinkService.getKindLabel(link.kind) }}:
              {{ directionLabel(link.parentInstanceId, link.childInstanceId) }}
            </v-chip>
            <v-btn
              v-if="canUnlinkLink(link)"
              size="x-small"
              variant="text"
              :disabled="mutation.busy.value"
              @click="unlink(link.id)"
            >
              Открепить
            </v-btn>
          </div>
        </div>
        <v-select
          v-model="kind"
          :items="kindOptions"
          item-title="title"
          item-value="value"
          label="Вид связи"
          density="compact"
        />
        <v-select
          v-model="targetId"
          :items="targetOptions"
          item-title="title"
          item-value="value"
          label="Карта-кандидат"
          density="compact"
          :disabled="targetOptions.length === 0"
        />
        <v-text-field v-model="positionText" label="Позиция (необязательно)" density="compact" />
        <v-alert v-if="mutation.error.value" type="error" density="compact">
          {{ mutation.error.value }}
          <template #append>
            <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
          </template>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
        <v-btn
          color="primary"
          :disabled="targetId === null || mutation.busy.value"
          :loading="mutation.busy.value"
          @click="createLink"
        >
          Создать
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
