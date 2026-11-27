<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameParticipantCandidate } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidate';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';
import { npcFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/npcFolderTreeService';
import { ALL_NPC_FOLDERS } from '@/modules/Roleplay/Game/Constant/NpcFolder/ALL_NPC_FOLDERS';

/** Слайдер выбора НПС для инициативы: папки слева, выбранные НПС справа. */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{ gameId: number }>();
const emit = defineEmits<{ select: [candidates: GameParticipantCandidate[]] }>();

const filterService = new GameNpcTagFilterService();
const folders = ref<GameNpcFolder[]>([]);
const items = ref<GameNpcListItem[]>([]);
const selected = ref<GameNpcListItem[]>([]);
const filters = ref<Record<string, FilterValue>>({});
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref<string | null>(null);
let loadSequence = 0;

const filterFields = computed<FilterField[]>(() => [
  {
    key: 'folder',
    label: 'Папка',
    type: 'select',
    options: [
      { label: 'Все папки', value: ALL_NPC_FOLDERS },
      { label: 'Без папки', value: '' },
      ...folders.value.map((folder) => ({
        label: npcFolderTreeService.path(folders.value, folder.code),
        value: folder.code,
      })),
    ],
  },
]);

watch(open, (value) => {
  if (!value) return;
  selected.value = [];
  filters.value = {};
  error.value = null;
  void loadFolders();
  void load();
});

async function loadFolders(): Promise<void> {
  try {
    const result = await getGameApi().getNpcFolders(props.gameId, true);
    folders.value = result.folders;
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить папки';
  }
}

async function load(append = false): Promise<void> {
  const sequence = ++loadSequence;
  if (append) loadingMore.value = true;
  else loading.value = true;
  error.value = null;
  try {
    const query = filterService.toListQuery(
      props.gameId,
      filters.value,
      append ? (nextCursor.value ?? undefined) : undefined,
      folders.value,
    );
    const result = await getGameApi().getNpcList(query);
    if (sequence !== loadSequence) return;
    items.value = append ? [...items.value, ...result.items] : result.items;
    nextCursor.value = result.nextCursor;
  } catch (caught) {
    if (sequence === loadSequence) error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить НПС';
  } finally {
    if (sequence === loadSequence) {
      loading.value = false;
      loadingMore.value = false;
    }
  }
}

function onFilterChange(model: Record<string, FilterValue>): void {
  filters.value = model;
  void load();
}

function isSelected(npc: GameNpcListItem): boolean {
  return selected.value.some((item) => item.id === npc.id);
}

function toggle(npc: GameNpcListItem): void {
  selected.value = isSelected(npc) ? selected.value.filter((item) => item.id !== npc.id) : [...selected.value, npc];
}

function folderLabel(code: string): string {
  return code === '' ? 'Без папки' : npcFolderTreeService.path(folders.value, code);
}

function confirm(): void {
  emit(
    'select',
    selected.value.map((npc) => ({
      entityKey: `npc:${npc.id}` as CombatEntityKey,
      kind: 'npc' as const,
      id: npc.id,
      name: npc.name,
      status: 'active' as const,
      availability: 'admissible' as const,
    })),
  );
  open.value = false;
}
</script>

<template>
  <SlidePanel
    v-model="open"
    width="calc(100vw - 120px)"
    max-width="1100px"
    body-flex
    :close-on-backdrop="false"
    :z-index="4000"
  >
    <div class="npc-select-slider__body d-flex">
      <div class="npc-select-slider__list">
        <div class="pa-3 pb-1">
          <FilterBar
            :fields="filterFields"
            :model-value="filters"
            placeholder="Поиск НПС"
            @update:model-value="onFilterChange"
          />
        </div>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mx-3 mb-2">{{ error }}</v-alert>
        <div v-if="loading" class="d-flex justify-center pa-4">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>
        <v-list v-else density="compact">
          <v-list-item v-for="npc in items" :key="npc.id" @click="toggle(npc)">
            <template #prepend>
              <v-checkbox-btn :model-value="isSelected(npc)" density="compact" @update:model-value="toggle(npc)" />
            </template>
            <v-list-item-title>{{ npc.name }}</v-list-item-title>
            <v-list-item-subtitle>{{ folderLabel(npc.folderCode ?? '') }}</v-list-item-subtitle>
          </v-list-item>
        </v-list>
        <div v-if="nextCursor && !loading" class="d-flex justify-center pa-3">
          <v-btn variant="text" size="small" :loading="loadingMore" @click="load(true)">Загрузить ещё</v-btn>
        </div>
      </div>

      <div class="npc-select-slider__selected flex-grow-1 overflow-auto pa-4">
        <div class="d-flex align-center ga-2 mb-3">
          <span class="text-h6">Выбранные НПС ({{ selected.length }})</span>
          <v-spacer />
          <v-btn color="primary" :disabled="selected.length === 0" @click="confirm">Добавить</v-btn>
        </div>
        <div v-if="selected.length === 0" class="text-body-2 text-medium-emphasis text-center pa-8">
          Выберите НПС из списка слева
        </div>
        <v-list v-else density="compact">
          <v-list-item v-for="npc in selected" :key="npc.id">
            <v-list-item-title>{{ npc.name }}</v-list-item-title>
            <template #append>
              <v-btn icon variant="text" size="x-small" title="Убрать" @click="toggle(npc)">
                <v-icon size="16">mdi-close</v-icon>
              </v-btn>
            </template>
          </v-list-item>
        </v-list>
      </div>
    </div>
  </SlidePanel>
</template>

<style scoped>
.npc-select-slider__body {
  min-height: 0;
}
.npc-select-slider__list {
  width: 400px;
  flex-shrink: 0;
  border-right: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  overflow-y: auto;
}
.npc-select-slider__selected {
  min-width: 0;
}
</style>
