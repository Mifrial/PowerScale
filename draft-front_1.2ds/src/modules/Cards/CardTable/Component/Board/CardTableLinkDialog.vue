<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import CardTableCardLinks from '@/modules/Cards/CardTable/Component/Board/CardTableCardLinks.vue';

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
  () => props.detail,
);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);
watch(isSwitching, (value) => {
  if (value) emit('update:modelValue', false);
});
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
    <v-card class="link-dialog">
      <v-card-title>Связи карты</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <CardTableCardLinks
          :detail="props.detail"
          :zone="props.zone"
          :card="props.card"
          :current-user-id="props.currentUserId"
          :show-create="false"
          @updated="emit('updated', $event)"
        />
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

<style scoped>
.link-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
