<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import BestiaryPackFileManager from '@/modules/Roleplay/Bestiary/Component/BestiaryPackFileManager.vue';
import BestiaryPackMoveCreatureDialog from '@/modules/Roleplay/Bestiary/Component/BestiaryPackMoveCreatureDialog.vue';
import BestiarySectionDialog from '@/modules/Roleplay/Bestiary/Component/BestiarySectionDialog.vue';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';

const props = defineProps<{
  packId: number;
  variations: BestiaryPackVariation[];
  creatures: BestiaryPackCreature[];
  sections: BestiarySection[];
  activeVariationId: number | null;
  activeSectionCode: string | null;
  canWrite: boolean;
}>();
const emit = defineEmits<{
  'update:activeVariationId': [value: number | null];
  'update:activeSectionCode': [value: string | null];
  changed: [];
  openEditor: [creatureId: number | null, variation: BestiaryPackVariation];
}>();

const error = ref<string | null>(null);
const moveEntry = ref<BestiaryPackCreature | null>(null);
const folderOpen = ref(false);

const activeVariationId = computed({
  get: () => props.activeVariationId,
  set: (value: number | null) => emit('update:activeVariationId', value),
});
const activeSectionCode = computed({
  get: () => props.activeSectionCode,
  set: (value: string | null) => emit('update:activeSectionCode', value),
});
const activeVariation = computed(
  () => props.variations.find((variation) => variation.id === props.activeVariationId) ?? null,
);
const canEdit = computed(
  () => props.canWrite && activeVariation.value?.active === true && activeVariation.value.packActive,
);
const moveOpen = computed({
  get: () => moveEntry.value !== null,
  set: (value: boolean) => {
    if (!value) moveEntry.value = null;
  },
});
const moveName = computed(() => moveEntry.value?.creatureName ?? 'Существо');
const folderParentPath = computed(() =>
  props.activeSectionCode === null ? '' : bestiarySectionTreeService.path(props.sections, props.activeSectionCode),
);
const folderOptions = computed(() => [
  { value: null, title: '— Корень —' },
  ...props.sections
    .map((section) => ({
      value: section.code,
      title: bestiarySectionTreeService.path(props.sections, section.code),
    }))
    .sort((left, right) => left.title.localeCompare(right.title)),
]);

function edit(creatureId: number): void {
  if (activeVariation.value) emit('openEditor', creatureId, activeVariation.value);
}

async function remove(entry: BestiaryPackCreature): Promise<void> {
  error.value = null;
  try {
    await getBestiaryPackApi().removeCreature(entry.variationId, entry.creatureId);
    emit('changed');
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось убрать существо из набора';
  }
}

function startMove(entry: BestiaryPackCreature): void {
  error.value = null;
  moveEntry.value = entry;
}

async function performMove(sectionCode: string | null): Promise<void> {
  const entry = moveEntry.value;
  if (entry === null) return;
  error.value = null;
  try {
    await getBestiaryPackApi().moveCreature(entry.variationId, entry.creatureId, sectionCode);
    moveEntry.value = null;
    emit('changed');
  } catch (exception) {
    moveEntry.value = null;
    error.value = exception instanceof Error ? exception.message : 'Не удалось переместить существо';
  }
}

async function onDrop(entry: BestiaryPackCreature, sectionCode: string | null): Promise<void> {
  error.value = null;
  try {
    await getBestiaryPackApi().moveCreature(entry.variationId, entry.creatureId, sectionCode);
    emit('changed');
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось переместить существо';
  }
}

function requestCreateFolder(): void {
  error.value = null;
  folderOpen.value = true;
}

async function createFolder(payload: {
  code: string;
  name: string;
  description: string;
  icon: string;
  parentCode: string | null;
}): Promise<void> {
  error.value = null;
  const next = bestiarySectionTreeService.add(props.sections, { id: 0, sortOrder: 0, ...payload });
  const errors = bestiarySectionTreeService.validate(next);
  if (errors.length > 0) {
    error.value = errors.join('. ');

    return;
  }
  try {
    await getBestiaryPackApi().savePackTree(props.packId, next);
    folderOpen.value = false;
    emit('changed');
  } catch (exception) {
    folderOpen.value = false;
    error.value = exception instanceof Error ? exception.message : 'Не удалось создать папку';
  }
}
</script>

<template>
  <v-card>
    <v-card-title>Существа набора</v-card-title>
    <v-card-text>
      <v-select
        v-model="activeVariationId"
        :items="
          variations.map((variation) => ({
            title: `${variation.spaceName || variation.spaceCode} · ревизия ${variation.revision}`,
            value: variation.id,
          }))
        "
        label="Вариация"
        class="mb-3"
      />
      <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
      <v-alert v-if="activeVariation && !activeVariation.active" type="warning" variant="tonal" class="mb-2">
        Вариация деактивирована
      </v-alert>

      <BestiaryPackFileManager
        v-if="activeVariationId !== null"
        v-model:active-section-code="activeSectionCode"
        :sections="sections"
        :creatures="creatures"
        :active-variation-id="activeVariationId"
        :can-write="canEdit"
        @open-creature="edit"
        @remove-creature="remove"
        @request-move="startMove"
        @drop-creature="onDrop"
        @request-create-folder="requestCreateFolder"
      />
    </v-card-text>

    <BestiaryPackMoveCreatureDialog
      v-model="moveOpen"
      :creature-name="moveName"
      :sections="sections"
      :current-section-code="activeSectionCode"
      @move="performMove"
    />

    <BestiarySectionDialog
      v-model="folderOpen"
      mode="create"
      :section="null"
      :parent-code="activeSectionCode"
      :parent-path="folderParentPath"
      :parent-options="folderOptions"
      :existing-codes="sections.map((section) => section.code)"
      :remove-blocked="null"
      @save="createFolder"
    />
  </v-card>
</template>
