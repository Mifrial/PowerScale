<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

const props = defineProps<{ detail: CardTableDetail; currentUserId: number | null }>();
const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
);
const roundInput = ref(props.detail.table.round);
const phaseInput = ref(props.detail.table.phase);
const canEditRound = computed(() => cardTableViewService.canSetRound(props.detail, props.currentUserId));
const canEditPhase = computed(() => cardTableViewService.canSetPhase(props.detail, props.currentUserId));

watch(
  () => [props.detail.table.round, props.detail.table.phase] as const,
  ([round, phase]) => {
    roundInput.value = round;
    phaseInput.value = phase;
  },
);

function saveRound(): void {
  const request = cardTableCommandService.buildSetRoundRequest(props.detail, Number(roundInput.value));
  void mutation.run(props.detail.table.id, () => getCardTableApi().setRound(request));
}

function savePhase(): void {
  const request = cardTableCommandService.buildSetPhaseRequest(props.detail, String(phaseInput.value));
  void mutation.run(props.detail.table.id, () => getCardTableApi().setPhase(request));
}
</script>

<template>
  <div class="progress-bar d-flex flex-wrap align-center ga-2">
    <v-chip size="small" variant="tonal">{{
      cardTablePresentationService.getRoundLabel(props.detail.table.round)
    }}</v-chip>
    <v-chip size="small" variant="tonal">{{
      cardTablePresentationService.getPhaseLabel(props.detail.table.phase)
    }}</v-chip>
    <v-chip size="small" color="primary" variant="tonal">
      {{ cardTablePresentationService.getTurnSeatLabel(props.detail) }}
    </v-chip>
    <template v-if="canEditRound">
      <v-text-field
        v-model.number="roundInput"
        type="number"
        label="Раунд"
        density="compact"
        hide-details
        style="max-width: 100px"
      />
      <v-btn size="small" variant="tonal" :disabled="mutation.busy.value" @click="saveRound">Сохранить раунд</v-btn>
    </template>
    <template v-if="canEditPhase">
      <v-text-field v-model="phaseInput" label="Фаза" density="compact" hide-details style="max-width: 200px" />
      <v-btn size="small" variant="tonal" :disabled="mutation.busy.value" @click="savePhase">Сохранить фазу</v-btn>
    </template>
    <v-alert v-if="mutation.error.value" type="error" density="compact">
      {{ mutation.error.value }}
      <template #append>
        <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">Повторить</v-btn>
      </template>
    </v-alert>
  </div>
</template>
