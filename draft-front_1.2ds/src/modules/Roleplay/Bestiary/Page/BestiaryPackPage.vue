<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import { useBestiaryCrumbStore } from '@/modules/Roleplay/Bestiary/Store/crumbs';
import BestiarySectionEditor from '@/modules/Roleplay/Bestiary/Component/BestiarySectionEditor.vue';
import BestiaryPackVariationPicker from '@/modules/Roleplay/Bestiary/Component/BestiaryPackVariationPicker.vue';
import BestiaryPackCreaturesPanel from '@/modules/Roleplay/Bestiary/Component/BestiaryPackCreaturesPanel.vue';
import BestiaryCreatureCopyDialog from '@/modules/Roleplay/Bestiary/Component/BestiaryCreatureCopyDialog.vue';
import BestiaryCreatureSheetDialog from '@/modules/Roleplay/Bestiary/Component/BestiaryCreatureSheetDialog.vue';

interface EditorState {
  creatureId: number | null;
  variation: BestiaryPackVariation;
  sectionCode: string | null;
}

type PackTab = 'sections' | 'variations' | 'creatures';

const props = defineProps<{ packId: number | string }>();
const view = ref<BestiaryPackView | null>(null);
const error = ref<string | null>(null);
const editorState = ref<EditorState | null>(null);
const activeTab = ref<PackTab>('creatures');
const activeVariationId = ref<number | null>(null);
const activeSectionCode = ref<string | null>(null);
const sectionCreateOpen = ref(false);
const variationCreateOpen = ref(false);
const copyDialogOpen = ref(false);

const packId = computed(() => Number(props.packId));
const canWrite = computed(() => view.value?.pack.canWrite ?? false);
const activeVariation = computed(
  () => view.value?.variations.find((variation) => variation.id === activeVariationId.value) ?? null,
);
const variationItems = computed(() =>
  (view.value?.variations ?? []).map((variation) => ({
    title: `${variation.spaceName || variation.spaceCode} · ревизия ${variation.revision}`,
    value: variation.id,
  })),
);

watch(
  () => view.value?.variations,
  (variations) => {
    if (!variations?.some((variation) => variation.id === activeVariationId.value)) {
      activeVariationId.value = variations?.[0]?.id ?? null;
    }
  },
  { immediate: true },
);

watch(
  () => view.value?.sections,
  (sections) => {
    if (
      sections !== undefined &&
      activeSectionCode.value !== null &&
      !sections.some((section) => section.code === activeSectionCode.value)
    ) {
      activeSectionCode.value = null;
    }
  },
  { immediate: true },
);

watch(activeTab, () => {
  sectionCreateOpen.value = false;
  variationCreateOpen.value = false;
  copyDialogOpen.value = false;
});

onMounted(load);

async function load(): Promise<void> {
  error.value = null;
  try {
    view.value = await getBestiaryPackApi().getPack(packId.value);
    useBestiaryCrumbStore().setPack(packId.value, view.value.pack.name);
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить пак';
  }
}

function openEditor(
  creatureId: number | null,
  variation: BestiaryPackVariation,
  sectionCode: string | null = activeSectionCode.value,
): void {
  error.value = null;
  editorState.value = { creatureId, variation, sectionCode };
}

function createCreature(): void {
  if (activeVariation.value) openEditor(null, activeVariation.value);
}

async function onCopied(): Promise<void> {
  await load();
}

async function onCreatureCreated(creatureId: number): Promise<void> {
  const state = editorState.value;
  if (state === null) return;
  error.value = null;
  try {
    const count =
      view.value?.creatures.filter(
        (entry) => entry.variationId === state.variation.id && entry.sectionCode === state.sectionCode,
      ).length ?? 0;
    await getBestiaryPackApi().setCreature(state.variation.id, creatureId, state.sectionCode, count);
    editorState.value = null;
    await load();
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось добавить существо в пак';
  }
}

async function onCreatureSaved(): Promise<void> {
  editorState.value = null;
  await load();
}
</script>

<template>
  <v-container>
    <v-alert v-if="error" type="error" variant="tonal">{{ error }}</v-alert>
    <template v-if="view">
      <Teleport to="#editor-actions" defer>
        <v-btn
          v-if="activeTab === 'creatures' && canWrite && activeVariation"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-content-copy"
          @click="copyDialogOpen = true"
        >
          Скопировать существо
        </v-btn>
        <v-btn
          v-if="activeTab === 'creatures' && canWrite && activeVariation"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-plus"
          @click="createCreature"
        >
          Создать существо
        </v-btn>
        <v-btn
          v-if="activeTab === 'sections' && canWrite"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-plus"
          @click="sectionCreateOpen = true"
        >
          Добавить раздел
        </v-btn>
        <v-btn
          v-if="activeTab === 'variations' && canWrite && view.pack.active"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-plus"
          @click="variationCreateOpen = true"
        >
          Добавить вариацию
        </v-btn>
      </Teleport>

      <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
        <v-tabs v-model="activeTab" color="primary" density="compact">
          <v-tab value="creatures">Наборы</v-tab>
          <v-tab value="sections">Разделы</v-tab>
          <v-tab value="variations">Вариации</v-tab>
        </v-tabs>
        <v-select
          v-if="variationItems.length > 0"
          v-model="activeVariationId"
          :items="variationItems"
          label="Вариация"
          density="compact"
          variant="solo"
          bg-color="surface"
          flat
          hide-details
          single-line
          class="pack-variation-select"
        />
      </div>
      <v-window v-model="activeTab">
        <v-window-item value="creatures">
          <BestiaryPackCreaturesPanel
            v-model:active-section-code="activeSectionCode"
            :active-variation-id="activeVariationId"
            :pack-id="packId"
            :variations="view.variations"
            :creatures="view.creatures"
            :sections="view.sections"
            :can-write="canWrite"
            @changed="load"
            @open-editor="openEditor"
          />
        </v-window-item>
        <v-window-item value="sections">
          <BestiarySectionEditor
            v-model:create-open="sectionCreateOpen"
            :active="activeTab === 'sections'"
            :pack-id="packId"
            :sections="view.sections"
            :can-write="canWrite"
            @saved="load"
          />
        </v-window-item>
        <v-window-item value="variations">
          <BestiaryPackVariationPicker
            v-model:create-open="variationCreateOpen"
            :pack-id="packId"
            :variations="view.variations"
            :can-write="canWrite"
            :pack-active="view.pack.active"
            @created="load"
            @changed="load"
          />
        </v-window-item>
      </v-window>

      <BestiaryCreatureCopyDialog
        v-model="copyDialogOpen"
        :variations="view.variations"
        :sections="view.sections"
        :creatures="view.creatures"
        :active-variation-id="activeVariationId"
        :default-section-code="activeSectionCode"
        @copied="onCopied"
      />

      <BestiaryCreatureSheetDialog
        v-if="editorState !== null"
        :model-value="true"
        :pack-id="packId"
        :variation="editorState.variation"
        :creature-id="editorState.creatureId ?? undefined"
        @update:model-value="editorState = null"
        @created="onCreatureCreated"
        @saved="onCreatureSaved"
      />
    </template>
  </v-container>
</template>

<style scoped>
.pack-variation-select {
  flex: 0 1 360px;
  max-width: 360px;
}
</style>
