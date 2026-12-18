<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { cardTableSetupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableSetupService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import CardTableCardPickerDialog from '@/modules/Cards/CardTable/Component/Prepare/CardTableCardPickerDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  scope: 'seat' | 'table';
  seatId: number | null;
}>();

const emit = defineEmits<{
  saved: [detail: CardTableDetail];
}>();

const choices = ref<TableSetupZoneChoice[]>([]);
const definitions = ref<Record<number, CardDefinition>>({});
const pickerOpen = ref(false);
const pickerZoneCode = ref('');
const saving = ref(false);
const error = ref<string | null>(null);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);

watch(isSwitching, (value) => {
  if (value) pickerOpen.value = false;
});

const manualZones = computed(() =>
  cardTableSetupService.getManualZones(props.detail.manifest, props.detail.table.mode, props.scope),
);
const title = computed(() => (props.scope === 'table' ? 'Ручные зоны стола' : 'Ручные стартовые зоны'));

function syncChoices(): void {
  choices.value =
    props.scope === 'table'
      ? cardTableSetupService.buildTableChoices(props.detail)
      : props.seatId === null
        ? []
        : cardTableSetupService.buildSeatChoices(props.detail, props.seatId);
}

async function loadDefinitions(): Promise<void> {
  const missing: number[] = [];
  const selected = new Set(choices.value.flatMap((choice) => choice.definitionIds));
  selected.forEach((definitionId) => {
    if (!definitions.value[definitionId]) missing.push(definitionId);
  });
  for (const definitionId of missing) {
    try {
      const definition = await getCardSetsApi().getCard(definitionId);
      definitions.value = { ...definitions.value, [definitionId]: definition };
    } catch {
      // Выключенное определение не отдаётся публичным чтением — показываем только id.
    }
  }
}

function selectedIds(zoneCode: string): number[] {
  return cardTableSetupService.getSelectedIds(choices.value, zoneCode);
}

function definitionTitle(definitionId: number): string {
  return definitions.value[definitionId]?.name ?? `Карта #${definitionId}`;
}

function openPicker(zoneCode: string): void {
  pickerZoneCode.value = zoneCode;
  pickerOpen.value = true;
}

function onPicked(definition: CardDefinition): void {
  definitions.value = { ...definitions.value, [definition.id]: definition };
  choices.value = cardTableSetupService.addDefinition(
    props.detail.manifest,
    props.detail.table.mode,
    props.scope,
    pickerZoneCode.value,
    definition,
    choices.value,
  );
  pickerOpen.value = false;
}

function remove(zoneCode: string, position: number): void {
  choices.value = cardTableSetupService.removeDefinitionAt(zoneCode, position, choices.value);
}

async function save(): Promise<void> {
  if (isSwitching.value) return;
  saving.value = true;
  error.value = null;
  try {
    const payload = choices.value.filter((choice) => choice.definitionIds.length > 0);
    const updated =
      props.scope === 'table'
        ? await getCardTableApi().setTableSetup(
            cardTableCommandService.buildSetTableSetupRequest(props.detail, payload),
          )
        : await getCardTableApi().setSeatSetup(
            cardTableCommandService.buildSetSeatSetupRequest(props.detail, props.seatId ?? 0, payload),
          );
    emit('saved', updated);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось сохранить сетап';
  } finally {
    saving.value = false;
  }
}

watch(
  () => [props.detail.table.version, props.seatId, props.scope],
  () => {
    syncChoices();
    void loadDefinitions();
  },
  { immediate: true },
);
</script>

<template>
  <v-card variant="outlined">
    <v-card-title>{{ title }}</v-card-title>
    <v-card-text class="d-flex flex-column ga-3">
      <v-alert v-if="error" type="error" density="compact">
        {{ error }}
        <template #append>
          <v-btn size="small" variant="tonal" :loading="saving" @click="save">Повторить</v-btn>
        </template>
      </v-alert>
      <div v-for="zone in manualZones" :key="zone.code" class="setup-zone">
        <div class="d-flex align-center ga-2">
          <div class="text-subtitle-2">{{ zone.title }}</div>
          <v-chip size="x-small" variant="tonal">
            {{ selectedIds(zone.code).length }} / {{ cardTableSetupService.getZoneLimit(zone).min }}–{{
              cardTableSetupService.getZoneLimit(zone).max
            }}
          </v-chip>
          <v-spacer />
          <v-btn
            size="small"
            variant="tonal"
            :disabled="selectedIds(zone.code).length >= cardTableSetupService.getZoneLimit(zone).max"
            @click="openPicker(zone.code)"
          >
            Добавить карту
          </v-btn>
        </div>
        <div class="d-flex flex-wrap ga-1 mt-1">
          <v-chip
            v-for="(definitionId, index) in selectedIds(zone.code)"
            :key="`${zone.code}-${index}`"
            size="small"
            closable
            @click:close="remove(zone.code, index)"
          >
            {{ definitionTitle(definitionId) }}
          </v-chip>
          <span v-if="selectedIds(zone.code).length === 0" class="text-caption text-medium-emphasis"> Не выбрано </span>
        </div>
      </div>
      <div v-if="manualZones.length === 0" class="text-medium-emphasis">В режиме нет ручных зон</div>
      <div class="d-flex">
        <v-spacer />
        <v-btn size="small" color="primary" :loading="saving" :disabled="isSwitching" @click="save">
          Сохранить выбор
        </v-btn>
      </div>
    </v-card-text>
    <CardTableCardPickerDialog
      v-model="pickerOpen"
      :ruleset="props.detail.table.ruleset"
      :manifest="props.detail.manifest"
      @picked="onPicked"
    />
  </v-card>
</template>

<style scoped>
.setup-zone {
  padding: 8px;
  border: 1px solid rgba(128, 128, 128, 0.2);
  border-radius: 6px;
}
</style>
