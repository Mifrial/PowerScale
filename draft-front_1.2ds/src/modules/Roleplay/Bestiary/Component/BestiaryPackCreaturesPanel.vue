<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import BestiaryPackExplorer from '@/modules/Roleplay/Bestiary/Component/BestiaryPackExplorer.vue';
import BestiaryPackMoveCreatureDialog from '@/modules/Roleplay/Bestiary/Component/BestiaryPackMoveCreatureDialog.vue';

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
  'update:activeSectionCode': [value: string | null];
  changed: [];
  openEditor: [creatureId: number | null, variation: BestiaryPackVariation];
}>();

const error = ref<string | null>(null);
const moveEntry = ref<BestiaryPackCreature | null>(null);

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
</script>

<template>
  <v-card>
    <v-card-text>
      <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
      <v-alert v-if="activeVariation && !activeVariation.active" type="warning" variant="tonal" class="mb-2">
        Вариация деактивирована
      </v-alert>

      <BestiaryPackExplorer
        v-if="activeVariationId !== null"
        v-model:active-section-code="activeSectionCode"
        :pack-id="packId"
        :sections="sections"
        :creatures="creatures"
        :active-variation-id="activeVariationId"
        :can-write="canEdit"
        @changed="emit('changed')"
        @open-creature="edit"
        @remove-creature="remove"
        @request-move="startMove"
        @drop-creature="onDrop"
      />
    </v-card-text>

    <BestiaryPackMoveCreatureDialog
      v-model="moveOpen"
      :creature-name="moveName"
      :sections="sections"
      :current-section-code="activeSectionCode"
      @move="performMove"
    />
  </v-card>
</template>
