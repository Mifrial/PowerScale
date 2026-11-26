<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { PackPickerCreature } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';
import { packPickerContent } from '@/modules/Roleplay/Bestiary/Utils/packPickerTree';

/** Проводник существ подключённых наборов: вариация → разделы → существа. */
const props = defineProps<{
  sources: BestiaryPackPickerSource[];
  selected: PackPickerCreature | null;
}>();
const emit = defineEmits<{
  select: [creature: PackPickerCreature];
}>();

const activeVariationId = ref<number | null>(props.sources[0]?.variationId ?? null);
const activeSectionCode = ref<string | null>(null);
const searchText = ref('');
const loading = ref(false);
const errorMessage = ref('');
const views = ref<Map<number, BestiaryPackView>>(new Map());

const currentSource = computed(
  () => props.sources.find((source) => source.variationId === activeVariationId.value) ?? null,
);
const currentView = computed(() =>
  currentSource.value === null ? null : (views.value.get(currentSource.value.packId) ?? null),
);
const filter = computed<BestiaryPackContentFilter>(() => ({
  name: searchText.value.trim().toLocaleLowerCase(),
  description: null,
}));
const content = computed(() =>
  currentSource.value === null || currentView.value === null
    ? null
    : packPickerContent(currentView.value, currentSource.value.variationId, activeSectionCode.value, filter.value),
);

watch(
  () => props.sources,
  () => {
    activeVariationId.value = props.sources[0]?.variationId ?? null;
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

function openSource(source: BestiaryPackPickerSource): void {
  activeVariationId.value = source.variationId;
  activeSectionCode.value = null;
}

function enter(code: string): void {
  activeSectionCode.value = code;
}

function goUp(): void {
  if (content.value === null) return;
  activeSectionCode.value = content.value.parentCode;
}

function isSelected(creature: PackPickerCreature): boolean {
  return (
    props.selected !== null &&
    props.selected.variationId === creature.variationId &&
    props.selected.creatureId === creature.creatureId
  );
}

function choose(creature: PackPickerCreature): void {
  emit('select', creature);
}
</script>

<template>
  <div>
    <div class="d-flex flex-wrap ga-2 mb-3">
      <v-btn
        v-for="source in sources"
        :key="source.variationId"
        :variant="source.variationId === activeVariationId ? 'tonal' : 'text'"
        :color="source.variationId === activeVariationId ? 'primary' : undefined"
        size="small"
        prepend-icon="mdi-folder"
        @click="openSource(source)"
      >
        {{ sourceLabel(source) }}
      </v-btn>
    </div>

    <v-alert v-if="errorMessage" type="error" variant="tonal" density="compact" class="mb-2">
      {{ errorMessage }}
    </v-alert>
    <div v-if="loading" class="d-flex justify-center pa-4">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>
    <template v-else-if="content">
      <v-text-field
        v-model="searchText"
        label="Поиск по названию"
        density="compact"
        clearable
        hide-details="auto"
        class="mb-2"
      />
      <div class="d-flex align-center ga-2 mb-2">
        <v-btn
          size="small"
          variant="text"
          prepend-icon="mdi-arrow-up"
          :disabled="content.parentCode === null"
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
          :active="isSelected(creature)"
          @click="choose(creature)"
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
