<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableCounterService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCounterService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

const props = defineProps<{
  detail: CardTableDetail;
  targetType: CounterTargetType;
  targetId: number | null;
  counters: Counter[];
  currentUserId: number | null;
  initialType?: string | null;
  initialCount?: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
  () => props.detail,
);
const typeOptions = computed(() =>
  cardTableCounterService.getActiveTokenTypes(props.detail.manifest).map((tokenType) => ({
    code: tokenType.code,
    title: tokenType.title,
  })),
);
const selectedType = ref(
  props.initialType && typeOptions.value.some((entry) => entry.code === props.initialType) ? props.initialType : '',
);
const newCount = ref(props.initialCount ?? 1);
const canEdit = computed(() =>
  cardTableViewService.canEditCounter(props.detail, props.targetType, props.targetId, props.currentUserId),
);
const sortedCounters = computed(() => cardTableCounterService.sortCounters(props.counters));

function setCounter(type: string, count: number): void {
  const request = cardTableCommandService.buildCounterSetRequest(
    props.detail,
    props.targetType,
    props.targetId,
    type,
    count,
  );
  void mutation.run(props.detail.table.id, () => getCardTableApi().setCounter(request));
}

function adjustCounter(type: string, delta: number): void {
  const request = cardTableCommandService.buildCounterAdjustRequest(
    props.detail,
    props.targetType,
    props.targetId,
    type,
    delta,
  );
  void mutation.run(props.detail.table.id, () => getCardTableApi().adjustCounter(request));
}

function removeCounter(type: string): void {
  const request = cardTableCommandService.buildCounterRemoveRequest(
    props.detail,
    props.targetType,
    props.targetId,
    type,
  );
  void mutation.run(props.detail.table.id, () => getCardTableApi().removeCounter(request));
}

function addCounter(): void {
  const type = selectedType.value || typeOptions.value[0]?.code || '';
  if (type === '') return;
  setCounter(type, newCount.value);
  selectedType.value = '';
  newCount.value = 1;
}
</script>

<template>
  <div class="counter-editor d-flex flex-column ga-1">
    <div v-for="counter in sortedCounters" :key="counter.type" class="d-flex align-center ga-1">
      <v-chip size="small" variant="tonal">
        {{ cardTablePresentationService.getCounterTypeLabel(props.detail.manifest, counter.type) }}:
        {{ counter.count }}
      </v-chip>
      <v-btn
        v-if="canEdit"
        icon="mdi-minus"
        size="x-small"
        variant="text"
        :disabled="mutation.busy.value"
        @click="adjustCounter(counter.type, -1)"
      />
      <v-btn
        v-if="canEdit"
        icon="mdi-plus"
        size="x-small"
        variant="text"
        :disabled="mutation.busy.value"
        @click="adjustCounter(counter.type, 1)"
      />
      <v-btn
        v-if="canEdit"
        icon="mdi-delete-outline"
        size="x-small"
        variant="text"
        :disabled="mutation.busy.value"
        @click="removeCounter(counter.type)"
      />
    </div>
    <div v-if="canEdit && typeOptions.length > 0" class="d-flex align-center ga-1">
      <v-select
        v-model="selectedType"
        :items="typeOptions"
        item-title="title"
        item-value="code"
        label="Тип"
        density="compact"
        hide-details
        style="max-width: 180px"
      />
      <v-text-field
        v-model.number="newCount"
        type="number"
        label="Число"
        density="compact"
        hide-details
        style="max-width: 90px"
      />
      <v-btn size="small" variant="tonal" :disabled="mutation.busy.value" @click="addCounter">Задать</v-btn>
    </div>
    <v-alert v-if="!canEdit" type="info" density="compact" variant="tonal">
      Нет прав на изменение счётчиков этой карты.
    </v-alert>
    <v-alert v-else-if="typeOptions.length === 0" type="info" density="compact" variant="tonal">
      В этой системе нет активных типов жетонов.
    </v-alert>
    <v-alert v-if="mutation.error.value" type="error" density="compact">
      {{ mutation.error.value }}
      <template #append>
        <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
      </template>
    </v-alert>
  </div>
</template>
