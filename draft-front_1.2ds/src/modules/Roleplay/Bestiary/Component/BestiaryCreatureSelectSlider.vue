<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import { CharacterSheetBody, characterHttpViewService } from '@/modules/Roleplay/Character/init';
import { SHEET_VISIBLE_SECTIONS } from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_SECTIONS';
import { getBestiaryApi } from '@/modules/Roleplay/Bestiary/init';
import BestiaryPackCreatureTree from '@/modules/Roleplay/Bestiary/Component/BestiaryPackCreatureTree.vue';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { PackPickerCreature, PackPickerTreeFilter } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';

/** Слайдер выбора существа из подключённых наборов. */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
  sources: BestiaryPackPickerSource[];
  picked: PackPickerCreature | null;
}>();
const emit = defineEmits<{
  select: [creature: PackPickerCreature];
}>();

const filters = ref<Record<string, FilterValue>>({});
const draft = ref<PackPickerCreature | null>(props.picked);
const creature = shallowRef<BestiaryCreature | null>(null);
const previewLoading = ref(false);
const previewError = ref('');

const filterFields = computed<FilterField[]>(() => [
  {
    key: 'variation',
    label: 'Набор',
    type: 'select',
    options: props.sources.map((source) => ({
      label: `${source.packName} · ${source.spaceCode} r${source.revision}`,
      value: source.variationId,
    })),
  },
  { key: 'description', label: 'Описание раздела', type: 'string' },
]);
const treeFilters = computed<PackPickerTreeFilter>(() => ({
  q: typeof filters.value.q === 'string' ? filters.value.q.trim().toLocaleLowerCase() : '',
  variationId: typeof filters.value.variation === 'number' ? filters.value.variation : null,
  description: descriptionFilter(filters.value.description),
}));
const version = computed(() =>
  creature.value === null
    ? null
    : characterHttpViewService.versionOf({
        name: creature.value.name,
        spaceCode: creature.value.version.spaceCode,
        rulesRevision: creature.value.version.rulesRevision,
        choices: creature.value.version.choices,
        sheet: creature.value.version.sheet,
      }),
);

watch(open, (value) => {
  if (value) draft.value = props.picked;
});
watch(
  draft,
  async (value) => {
    creature.value = null;
    previewError.value = '';
    const creatureId = value?.creatureId ?? null;
    if (creatureId === null) return;
    previewLoading.value = true;
    try {
      creature.value = await getBestiaryApi().get(creatureId);
    } catch (error: unknown) {
      previewError.value = error instanceof Error ? error.message : 'Не удалось загрузить лист существа';
    } finally {
      previewLoading.value = false;
    }
  },
  { immediate: true },
);

function descriptionFilter(value: FilterValue | undefined): { value: string; exact: boolean } | null {
  if (value === undefined || value === null || typeof value !== 'object' || Array.isArray(value)) return null;
  if (!('mode' in value) || !('value' in value) || typeof value.value !== 'string') return null;

  return { value: value.value, exact: value.mode === 'equals' };
}

function choose(): void {
  if (draft.value === null) return;
  emit('select', draft.value);
  open.value = false;
}
</script>

<template>
  <SlidePanel
    v-model="open"
    width="calc(100vw - 120px)"
    max-width="1200px"
    body-flex
    :close-on-backdrop="false"
    :z-index="4000"
  >
    <template #header>
      <div class="d-flex align-center ga-2">
        <v-icon icon="mdi-file-find" size="small" />
        <span class="text-subtitle-1">Выбрать существо из наборов</span>
      </div>
    </template>

    <div class="creature-select-slider__body d-flex">
      <div class="creature-select-slider__list">
        <div class="pa-3 pb-1">
          <FilterBar
            :fields="filterFields"
            :model-value="filters"
            placeholder="Поиск по подключённым наборам"
            @update:model-value="filters = $event"
          />
        </div>
        <BestiaryPackCreatureTree :sources="sources" :filters="treeFilters" :picked="draft" @pick="draft = $event" />
      </div>

      <div class="creature-select-slider__preview flex-grow-1 overflow-auto pa-4">
        <div v-if="draft === null" class="text-body-2 text-medium-emphasis text-center pa-8">
          Выберите существо из подключённого набора
        </div>
        <template v-else>
          <div class="d-flex align-center flex-wrap ga-2 mb-3">
            <span class="text-h6">{{ creature?.name ?? draft?.name }}</span>
            <v-chip v-for="tag in creature?.tags ?? []" :key="tag.code" size="x-small" variant="tonal">
              {{ tag.label }}
            </v-chip>
          </div>
          <v-alert v-if="previewError" type="error" variant="tonal" density="compact" class="mb-3">
            {{ previewError }}
          </v-alert>
          <div v-else-if="previewLoading" class="d-flex justify-center pa-6">
            <v-progress-circular indeterminate width="2" size="28" color="primary" />
          </div>
          <CharacterSheetBody
            v-else-if="creature && version"
            :name="creature.name"
            :version="version"
            :space-id="creature.version.spaceId"
            :visible-sections="SHEET_VISIBLE_SECTIONS"
          />
        </template>
      </div>
    </div>

    <template #footer>
      <v-spacer />
      <v-btn variant="text" @click="open = false">Отмена</v-btn>
      <v-btn color="primary" :disabled="draft === null" @click="choose">Выбрать</v-btn>
    </template>
  </SlidePanel>
</template>

<style scoped>
.creature-select-slider__body {
  min-height: 0;
}
.creature-select-slider__list {
  width: 380px;
  flex-shrink: 0;
  border-right: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  overflow-y: auto;
}
.creature-select-slider__preview {
  min-width: 0;
}
</style>
