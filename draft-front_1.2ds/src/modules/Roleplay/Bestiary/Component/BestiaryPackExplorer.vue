<script setup lang="ts">
import { computed, ref } from 'vue';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import { packContentFilterFields } from '@/modules/Roleplay/Bestiary/Constant/Grid/packContent/filterFields';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import BestiaryPackFileManager from '@/modules/Roleplay/Bestiary/Component/BestiaryPackFileManager.vue';
import BestiarySectionDialog from '@/modules/Roleplay/Bestiary/Component/BestiarySectionDialog.vue';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';

const props = defineProps<{
  packId: number;
  sections: BestiarySection[];
  creatures: BestiaryPackCreature[];
  activeVariationId: number | null;
  activeSectionCode: string | null;
  canWrite: boolean;
}>();
const emit = defineEmits<{
  'update:activeSectionCode': [value: string | null];
  changed: [];
  openCreature: [creatureId: number];
  requestMove: [entry: BestiaryPackCreature];
  removeCreature: [entry: BestiaryPackCreature];
  dropCreature: [entry: BestiaryPackCreature, sectionCode: string | null];
}>();

const filters = ref<Record<string, FilterValue>>({});
const error = ref<string | null>(null);
const createOpen = ref(false);
const editedCode = ref<string | null>(null);
const editRemoveBlocked = 'Удаление раздела доступно на вкладке «Разделы»';

const activeSectionCode = computed({
  get: () => props.activeSectionCode,
  set: (value: string | null) => emit('update:activeSectionCode', value),
});
const contentFilter = computed<BestiaryPackContentFilter>(() => ({
  name: lowerTrim(filters.value.q),
  description: descriptionFilter(filters.value.description),
}));
const editedSection = computed(() => props.sections.find((section) => section.code === editedCode.value) ?? null);
const editOpen = computed({
  get: () => editedCode.value !== null,
  set: (value: boolean) => {
    if (!value) editedCode.value = null;
  },
});
const createParentPath = computed(() =>
  props.activeSectionCode === null ? '' : bestiarySectionTreeService.path(props.sections, props.activeSectionCode),
);
const createParentOptions = computed(() => sectionOptions([]));
const editParentPath = computed(() =>
  editedSection.value === null ? '' : bestiarySectionTreeService.path(props.sections, editedSection.value.code),
);
const editParentOptions = computed(() =>
  sectionOptions(
    editedSection.value === null
      ? []
      : bestiarySectionTreeService.descendantCodes(props.sections, editedSection.value.code),
  ),
);

function lowerTrim(value: unknown): string {
  return typeof value === 'string' ? value.trim().toLowerCase() : '';
}

function descriptionFilter(value: FilterValue | undefined): { value: string; exact: boolean } | null {
  if (typeof value !== 'object' || value === null || Array.isArray(value) || !('value' in value)) return null;
  const text = lowerTrim(value.value);
  if (text === '') return null;

  return { value: text, exact: 'mode' in value && value.mode === 'equals' };
}

function sectionOptions(excludedCodes: string[]): { value: string | null; title: string }[] {
  return [
    { value: null, title: '— Корень —' },
    ...props.sections
      .filter((section) => !excludedCodes.includes(section.code))
      .map((section) => ({
        value: section.code,
        title: bestiarySectionTreeService.path(props.sections, section.code),
      }))
      .sort((left, right) => left.title.localeCompare(right.title)),
  ];
}

function startEdit(section: BestiarySection): void {
  error.value = null;
  editedCode.value = section.code;
}

function onDrop(entry: BestiaryPackCreature, sectionCode: string | null): void {
  emit('dropCreature', entry, sectionCode);
}

async function saveSection(
  payload: { code: string; name: string; description: string; icon: string; parentCode: string | null },
  code: string | null,
): Promise<void> {
  error.value = null;
  const next =
    code === null
      ? bestiarySectionTreeService.add(props.sections, { id: 0, sortOrder: 0, ...payload })
      : bestiarySectionTreeService.update(props.sections, code, payload);
  const errors = bestiarySectionTreeService.validate(next);
  if (errors.length > 0) {
    error.value = errors.join('. ');

    return;
  }
  try {
    await getBestiaryPackApi().savePackTree(props.packId, next);
    createOpen.value = false;
    editedCode.value = null;
    emit('changed');
  } catch (exception) {
    createOpen.value = false;
    editedCode.value = null;
    error.value = exception instanceof Error ? exception.message : 'Не удалось сохранить раздел';
  }
}
</script>

<template>
  <div>
    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
    <FilterBar
      :fields="packContentFilterFields"
      :model-value="filters"
      placeholder="Поиск по существам и разделам"
      @update:model-value="filters = $event"
    />
    <div class="mt-4">
      <BestiaryPackFileManager
        v-model:active-section-code="activeSectionCode"
        :sections="sections"
        :creatures="creatures"
        :active-variation-id="activeVariationId"
        :can-write="canWrite"
        :filter="contentFilter"
        @open-creature="emit('openCreature', $event)"
        @remove-creature="emit('removeCreature', $event)"
        @request-move="emit('requestMove', $event)"
        @drop-creature="onDrop"
        @request-create-folder="createOpen = true"
        @request-edit-section="startEdit"
      />
    </div>

    <BestiarySectionDialog
      v-model="createOpen"
      mode="create"
      :section="null"
      :parent-code="activeSectionCode"
      :parent-path="createParentPath"
      :parent-options="createParentOptions"
      :existing-codes="sections.map((section) => section.code)"
      :remove-blocked="null"
      @save="saveSection($event, null)"
    />
    <BestiarySectionDialog
      v-model="editOpen"
      mode="edit"
      :section="editedSection"
      :parent-code="editedSection?.parentCode ?? null"
      :parent-path="editParentPath"
      :parent-options="editParentOptions"
      :existing-codes="sections.map((section) => section.code)"
      :remove-blocked="editRemoveBlocked"
      @save="saveSection($event, editedCode)"
    />
  </div>
</template>
