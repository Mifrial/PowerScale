<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { PackPickerCreature, PackPickerTreeFilter } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';
import { packPickerContent } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';
import { creatureCountLabel } from '@/modules/Roleplay/Bestiary/Utils/creatureCountLabel';
import { bestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryPackFileTreeService';

/** Дерево выбора: подключённые вариации → разделы набора → существа. */
const props = defineProps<{
  sources: BestiaryPackPickerSource[];
  filters: PackPickerTreeFilter;
  picked: PackPickerCreature | null;
}>();
const emit = defineEmits<{
  pick: [creature: PackPickerCreature];
}>();

const activeVariationId = ref<number | null>(null);
const activeSectionCode = ref<string | null>(null);
const loading = ref(false);
const errorMessage = ref('');
const views = ref<Map<number, BestiaryPackView>>(new Map());

const filter = computed<BestiaryPackContentFilter>(() => ({
  name: props.filters.q,
  description: props.filters.description,
}));
const rootSources = computed(() => {
  const needle = props.filters.q;
  const variationId = props.filters.variationId;

  return props.sources.filter(
    (source) =>
      (variationId === null || source.variationId === variationId) &&
      (needle === '' || sourceLabel(source).toLocaleLowerCase().includes(needle) || sourceHasCreature(source)),
  );
});
const currentSource = computed(
  () => props.sources.find((source) => source.variationId === activeVariationId.value) ?? null,
);
const currentView = computed(() =>
  currentSource.value === null ? null : (views.value.get(currentSource.value.packId) ?? null),
);
const content = computed(() =>
  currentSource.value === null || currentView.value === null
    ? null
    : packPickerContent(currentView.value, currentSource.value.variationId, activeSectionCode.value, filter.value),
);

watch(
  () => props.sources,
  () => {
    activeVariationId.value = null;
    activeSectionCode.value = null;
    void load();
  },
  { deep: true },
);
onMounted(() => void load());

async function load(): Promise<void> {
  loading.value = true;
  errorMessage.value = '';
  const next = new Map<number, BestiaryPackView>();
  try {
    for (const packId of [...new Set(props.sources.map((source) => source.packId))]) {
      next.set(packId, await getBestiaryPackApi().getPack(packId));
    }
    views.value = next;
  } catch (error: unknown) {
    errorMessage.value = error instanceof Error ? error.message : 'Не удалось загрузить наборы существ';
  } finally {
    loading.value = false;
  }
}

function sourceLabel(source: BestiaryPackPickerSource): string {
  return `${source.packName} · ${source.spaceCode} r${source.revision}`;
}

function sourceCount(source: BestiaryPackPickerSource): string {
  const view = views.value.get(source.packId);
  if (!view) return creatureCountLabel(0);

  return creatureCountLabel(
    bestiaryPackFileTreeService.variationCreatureCount(view.creatures, source.variationId, filter.value),
  );
}

function sourceHasCreature(source: BestiaryPackPickerSource): boolean {
  const view = views.value.get(source.packId);

  return (
    view !== undefined &&
    bestiaryPackFileTreeService.variationCreatureCount(view.creatures, source.variationId, filter.value) > 0
  );
}

function openSource(variationId: number): void {
  activeVariationId.value = variationId;
  activeSectionCode.value = null;
}

function backToSources(): void {
  activeVariationId.value = null;
  activeSectionCode.value = null;
}

function enter(code: string): void {
  activeSectionCode.value = code;
}

function goUp(): void {
  if (content.value === null) return;
  activeSectionCode.value = content.value.parentCode;
}

function isPicked(creature: PackPickerCreature): boolean {
  return (
    props.picked !== null &&
    props.picked.variationId === creature.variationId &&
    props.picked.creatureId === creature.creatureId
  );
}
</script>

<template>
  <div class="picker-tree">
    <v-alert v-if="errorMessage" type="error" variant="tonal" density="compact" class="mb-2">
      {{ errorMessage }}
    </v-alert>
    <div v-if="loading" class="d-flex justify-center pa-4">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <template v-else-if="activeVariationId === null">
      <v-list density="compact" class="pa-0 pt-3">
        <v-list-item v-for="source in rootSources" :key="source.variationId" @click="openSource(source.variationId)">
          <template #prepend>
            <v-icon icon="mdi-folder" />
          </template>
          <v-list-item-title>{{ source.packName }}</v-list-item-title>
          <v-list-item-subtitle
            >{{ source.spaceCode }} r{{ source.revision }} · {{ sourceCount(source) }}</v-list-item-subtitle
          >
        </v-list-item>
      </v-list>
      <div v-if="rootSources.length === 0" class="text-body-2 text-medium-emphasis text-center pa-4">
        Наборы не найдены
      </div>
    </template>
    <template v-else-if="currentSource && content">
      <div class="d-flex flex-column align-start px-3 pt-3 pb-1">
        <v-btn size="small" variant="text" prepend-icon="mdi-arrow-left" @click="backToSources">К наборам</v-btn>
        <span class="text-caption text-medium-emphasis pb-1">{{ sourceLabel(currentSource) }}</span>
      </div>
      <div class="d-flex align-center ga-2 px-3 pb-2">
        <v-btn
          size="small"
          variant="text"
          prepend-icon="mdi-arrow-up"
          :disabled="content.parentCode === null && activeSectionCode === null"
          @click="goUp"
        >
          Наверх
        </v-btn>
        <span class="text-caption text-medium-emphasis">
          <template v-for="(crumb, index) in content.path" :key="crumb.code">
            {{ index > 0 ? ' / ' : '' }}{{ crumb.name }}
          </template>
        </span>
      </div>
      <v-list density="compact" class="pa-0">
        <v-list-item v-for="folder in content.folders" :key="folder.code" @click="enter(folder.code)">
          <template #prepend>
            <v-icon :icon="folder.icon || 'mdi-folder'" />
          </template>
          <v-list-item-title>{{ folder.name }}</v-list-item-title>
          <v-list-item-subtitle>{{ folder.countLabel }}</v-list-item-subtitle>
        </v-list-item>
        <v-list-item
          v-for="creature in content.creatures"
          :key="`${creature.variationId}:${creature.creatureId}`"
          :active="isPicked(creature)"
          @click="emit('pick', creature)"
        >
          <template #prepend>
            <v-icon icon="mdi-file-outline" />
          </template>
          <v-list-item-title>{{ creature.name }}</v-list-item-title>
        </v-list-item>
      </v-list>
      <div v-if="content.emptyText" class="text-body-2 text-medium-emphasis text-center pa-4">
        {{ content.emptyText }}
      </div>
    </template>
  </div>
</template>

<style scoped>
.picker-tree {
  overflow-y: auto;
}
</style>
