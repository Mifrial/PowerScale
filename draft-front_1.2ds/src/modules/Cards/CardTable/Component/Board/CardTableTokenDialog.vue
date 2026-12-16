<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableOverrideInput } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideInput';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTableTokenService } from '@/modules/Cards/CardTable/Service/Instance/cardTableTokenService';
import { cardTableLinkService } from '@/modules/Cards/CardTable/Service/Instance/cardTableLinkService';
import CardTableCardPickerDialog from '@/modules/Cards/CardTable/Component/Prepare/CardTableCardPickerDialog.vue';
import CardTableTokenOverridesEditor from '@/modules/Cards/CardTable/Component/Board/CardTableTokenOverridesEditor.vue';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  currentUserId: number | null;
  initialSourceInstanceId?: number | null;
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
const mode = ref<'definition' | 'copy'>('definition');
const pickedDefinition = ref<CardDefinition | null>(null);
const sourceInstanceId = ref<number | null>(null);
const targetZoneId = ref<number | null>(null);
const destroyAtTurnEnd = ref(false);
const pickerOpen = ref(false);
const startOverrides = shallowRef<CardTableOverrideInput[]>([]);
const startOverridesValid = ref(true);
const editorKey = ref(0);
const targetZones = computed(() => cardTableTokenService.getTargetZones(props.detail, props.currentUserId));
const copySources = computed(() => cardTableTokenService.getCopySources(props.detail, props.currentUserId));
const selectedDefinition = computed<CardDefinition | null>(() => {
  if (mode.value === 'definition') return pickedDefinition.value;
  const source = copySources.value.find((entry) => entry.card.id === sourceInstanceId.value);
  if (!source) return null;

  return source.card.definition;
});
const sourceOptions = computed(() =>
  copySources.value.map((entry) => ({
    value: entry.card.id,
    title: `${cardTableLinkService.getCardTitle(entry.card)} (${entry.zone.title || entry.zone.code})`,
  })),
);
const modeOptions = [
  { value: 'definition' as const, title: 'Из определения' },
  { value: 'copy' as const, title: 'Копия существующей карты' },
];
const canCreate = computed(() => {
  if (targetZoneId.value === null) return false;
  if (mode.value === 'definition') return pickedDefinition.value !== null;

  return sourceInstanceId.value !== null;
});

function onPicked(definition: CardDefinition): void {
  pickedDefinition.value = definition;
  pickerOpen.value = false;
}

async function createToken(): Promise<void> {
  const definitionId = mode.value === 'definition' && pickedDefinition.value ? pickedDefinition.value.id : null;
  const sourceId = mode.value === 'copy' ? sourceInstanceId.value : null;
  const validation = cardTableTokenService.validateSourceChoice(definitionId, sourceId);
  if (validation !== null || targetZoneId.value === null) {
    mutation.error.value = validation ?? 'Выберите целевую зону';
    mutation.conflict.value = false;

    return;
  }

  if (!startOverridesValid.value) {
    mutation.error.value = 'Исправьте стартовые оверрайды';
    mutation.conflict.value = false;

    return;
  }

  const overrides: CardTableOverrideInput[] = [
    ...startOverrides.value,
    ...(destroyAtTurnEnd.value ? [cardTableTokenService.buildDestroyOverride()] : []),
  ];
  const request = cardTableCommandService.buildCreateTokenRequest(
    props.detail,
    definitionId,
    sourceId,
    targetZoneId.value,
    overrides,
  );
  await mutation.run(props.detail.table.id, () => getCardTableApi().createToken(request));
  if (!mutation.error.value) emit('update:modelValue', false);
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    const initialSource = props.initialSourceInstanceId ?? null;
    mode.value = initialSource !== null ? 'copy' : 'definition';
    sourceInstanceId.value = initialSource;
    pickedDefinition.value = null;
    destroyAtTurnEnd.value = false;
    startOverrides.value = [];
    startOverridesValid.value = true;
    editorKey.value += 1;
    targetZoneId.value = targetZones.value[0]?.id ?? null;
    mutation.clearError();
  },
);

watch(
  () => selectedDefinition.value?.id ?? null,
  () => {
    startOverrides.value = [];
    startOverridesValid.value = true;
    editorKey.value += 1;
  },
);

watch(mode, (next) => {
  mutation.clearError();
  if (next === 'definition') sourceInstanceId.value = null;
  else pickedDefinition.value = null;
});
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="560" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Создать фишку или копию</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-select
          v-model="mode"
          :items="modeOptions"
          item-title="title"
          item-value="value"
          label="Режим"
          density="compact"
        />
        <template v-if="mode === 'definition'">
          <div class="d-flex align-center ga-2">
            <v-chip v-if="pickedDefinition" size="small" variant="tonal">{{ pickedDefinition.name }}</v-chip>
            <span v-else class="text-caption text-medium-emphasis">Определение не выбрано</span>
            <v-btn size="small" variant="tonal" @click="pickerOpen = true">Выбрать карту</v-btn>
          </div>
        </template>
        <v-select
          v-else
          v-model="sourceInstanceId"
          :items="sourceOptions"
          item-title="title"
          item-value="value"
          label="Исходная карта"
          density="compact"
        />
        <v-select
          v-model="targetZoneId"
          :items="targetZones"
          item-title="title"
          item-value="id"
          label="Целевая зона"
          density="compact"
        />
        <CardTableTokenOverridesEditor
          v-if="selectedDefinition"
          :key="editorKey"
          v-model="startOverrides"
          :definition="selectedDefinition"
          :manifest="props.detail.manifest"
          @valid="startOverridesValid = $event"
        />
        <v-checkbox v-model="destroyAtTurnEnd" label="Уничтожить в конце хода" density="compact" hide-details />
        <v-alert v-if="mutation.error.value" type="error" density="compact">
          {{ mutation.error.value }}
          <template #append>
            <v-btn v-if="mutation.canRetry.value" size="small" variant="tonal" @click="mutation.retry">
              Повторить
            </v-btn>
          </template>
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
        <v-btn
          color="primary"
          :disabled="!canCreate || !startOverridesValid || mutation.busy.value"
          :loading="mutation.busy.value"
          @click="createToken"
        >
          Создать
        </v-btn>
      </v-card-actions>
    </v-card>
    <CardTableCardPickerDialog
      v-model="pickerOpen"
      :ruleset="props.detail.table.ruleset"
      :manifest="props.detail.manifest"
      @picked="onPicked"
    />
  </v-dialog>
</template>
