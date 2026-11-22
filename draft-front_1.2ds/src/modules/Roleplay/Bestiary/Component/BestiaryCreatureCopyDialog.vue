<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';

const props = defineProps<{
  modelValue: boolean;
  variations: BestiaryPackVariation[];
  sections: BestiarySection[];
  creatures: BestiaryPackCreature[];
  activeVariationId: number | null;
  defaultSectionCode?: string | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  copied: [];
}>();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});

const variationId = ref<number | null>(null);
const creatureId = ref<number | null>(null);
const sectionCode = ref<string | null>(null);
const candidates = ref<BestiaryCreature[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);

const variationItems = computed(() =>
  props.variations.map((variation) => ({
    title: `${variation.spaceName || variation.spaceCode} · ревизия ${variation.revision}`,
    value: variation.id,
  })),
);
const variation = computed(() => props.variations.find((item) => item.id === variationId.value) ?? null);
const sectionItems = computed(() => [
  { title: 'Без раздела', value: null },
  ...props.sections
    .map((section) => ({
      title: bestiarySectionTreeService.path(props.sections, section.code),
      value: section.code,
    }))
    .sort((left, right) => left.title.localeCompare(right.title)),
]);
const sortOrder = computed(
  () =>
    props.creatures.filter(
      (entry) => entry.variationId === variationId.value && entry.sectionCode === sectionCode.value,
    ).length,
);

watch(open, (value) => {
  if (!value) return;
  error.value = null;
  creatureId.value = null;
  sectionCode.value = props.defaultSectionCode ?? null;
  variationId.value = props.activeVariationId;
  if (variationId.value !== null) void loadCandidates(variationId.value);
});

function onVariationChange(value: number | null): void {
  creatureId.value = null;
  if (value !== null) void loadCandidates(value);
}

async function loadCandidates(targetVariationId: number): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const page = await getBestiaryPackApi().findVariationCandidates({ variationId: targetVariationId });
    candidates.value = page.items;
  } catch (exception) {
    candidates.value = [];
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить существ';
  } finally {
    loading.value = false;
  }
}

async function add(): Promise<void> {
  if (variationId.value === null || creatureId.value === null) return;
  error.value = null;
  try {
    await getBestiaryPackApi().setCreature(variationId.value, creatureId.value, sectionCode.value, sortOrder.value);
    emit('copied');
    open.value = false;
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось добавить существо';
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card>
      <v-card-title>Скопировать существо</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
        <v-select
          v-model="variationId"
          :items="variationItems"
          label="Вариация"
          variant="outlined"
          density="comfortable"
          class="mb-3"
          @update:model-value="onVariationChange"
        />
        <v-autocomplete
          v-model="creatureId"
          :items="candidates.map((creature) => ({ title: creature.name, value: creature.id }))"
          :loading="loading"
          label="Существо из библиотеки"
          no-data-text="Подходящих существ нет"
          variant="outlined"
          density="comfortable"
          class="mb-3"
        />
        <v-select
          v-model="sectionCode"
          :items="sectionItems"
          item-title="title"
          item-value="value"
          label="Раздел"
          variant="outlined"
          density="comfortable"
        />
        <div class="text-caption text-medium-emphasis mt-3">
          Создаётся вхождение шаблона в выбранную вариацию; само существо не изменяется.
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn
          color="primary"
          :disabled="creatureId === null || variation === null || !variation.active || !variation.packActive"
          @click="add"
        >
          Добавить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
