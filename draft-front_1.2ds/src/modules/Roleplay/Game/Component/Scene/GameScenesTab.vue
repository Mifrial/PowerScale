<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { SceneSummary } from '@/modules/Roleplay/Scene/Dto/SceneSummary';
import GameSceneCreateDialog from '@/modules/Roleplay/Game/Component/Scene/GameSceneCreateDialog.vue';
import { GAME_SCENE_FILTER_FIELDS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_FILTER_FIELDS';
import { GAME_SCENE_PHASE_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_PHASE_LABELS';
import {
  GAME_SCENE_STATUS_LABELS,
  gameSceneStatusOf,
} from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_STATUS_LABELS';
import { getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { getSceneApi } from '@/modules/Roleplay/Scene/init';

const props = defineProps<{
  gameId: number;
  canEdit: boolean;
}>();

const router = useRouter();
const scenes = ref<GameSceneSummary[]>([]);
const filters = ref<Record<string, FilterValue>>({});
const loading = ref(false);
const error = ref<string | null>(null);
const createOpen = ref(false);
const creating = ref(false);
const locations = ref<SceneSummary[]>([]);
const locationsLoading = ref(false);
const locationsError = ref<string | null>(null);
const currentLoadingId = ref<number | null>(null);

const query = computed(() => (typeof filters.value.q === 'string' ? filters.value.q.trim().toLowerCase() : ''));
const phase = computed(() => (typeof filters.value.phase === 'string' ? filters.value.phase : ''));
const visibleScenes = computed(() =>
  scenes.value.filter((scene) => {
    const byPhase = phase.value === '' || scene.status === phase.value;
    const byQuery =
      query.value === '' ||
      scene.name.toLowerCase().includes(query.value) ||
      scene.description.toLowerCase().includes(query.value);

    return byPhase && byQuery;
  }),
);

onMounted(() => {
  void load();
});

watch(
  () => props.gameId,
  () => {
    void load();
  },
);

async function load(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    scenes.value = (await getGameSceneApi().listScenes(props.gameId)).scenes;
  } catch (exception) {
    error.value = messageOf(exception);
  } finally {
    loading.value = false;
  }
}

async function openCreateDialog(): Promise<void> {
  createOpen.value = true;
  if (locations.value.length > 0) return;
  locationsLoading.value = true;
  locationsError.value = null;
  try {
    const page = await getSceneApi().findPage({ limit: 100, offset: 0, isArchived: false });
    locations.value = page.items;
  } catch {
    locationsError.value = 'Не удалось загрузить локации';
  } finally {
    locationsLoading.value = false;
  }
}

async function createScene(locationId: number, name: string): Promise<void> {
  creating.value = true;
  error.value = null;
  try {
    const created = await getGameSceneApi().copy({
      gameId: props.gameId,
      locationId,
      ...(name === '' ? {} : { name }),
    });
    createOpen.value = false;
    await load();
    await open(created.id);
  } catch (exception) {
    error.value = messageOf(exception);
  } finally {
    creating.value = false;
  }
}

async function open(sceneId: number): Promise<void> {
  await router.push({ name: 'GameSceneDetail', params: { id: props.gameId, sceneId } });
}

async function makeCurrent(scene: GameSceneSummary): Promise<void> {
  currentLoadingId.value = scene.id;
  error.value = null;
  try {
    await getGameSceneApi().setCurrent(scene.id);
    await load();
  } catch (exception) {
    error.value = messageOf(exception);
  } finally {
    currentLoadingId.value = null;
  }
}

function canMakeCurrent(scene: GameSceneSummary): boolean {
  return props.canEdit && !scene.isCurrent && (scene.status === 'preparing' || scene.status === 'active');
}

function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
}

function statusColor(scene: GameSceneSummary): string {
  return gameSceneStatusOf(scene.status) === 'ready' ? 'primary' : 'info';
}

function formatDate(unix: number): string {
  return new Date(unix * 1000).toLocaleString();
}

function messageOf(exception: unknown): string {
  return exception instanceof Error ? exception.message : 'Не удалось загрузить сцены';
}
</script>

<template>
  <div>
    <Teleport to="#editor-actions" defer>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="load"> Обновить </v-btn>
      <v-btn v-if="canEdit" color="primary" size="small" prepend-icon="mdi-plus" @click="openCreateDialog">
        Из локации
      </v-btn>
    </Teleport>

    <v-card>
      <v-card-text>
        <FilterBar
          :model-value="filters"
          :fields="GAME_SCENE_FILTER_FIELDS"
          placeholder="Поиск сцен"
          @update:model-value="onFilterChange"
        />

        <v-alert v-if="error" type="error" variant="tonal" class="mt-4">
          {{ error }}
          <v-btn variant="text" size="small" @click="load">Повторить</v-btn>
        </v-alert>

        <v-progress-linear v-if="loading" indeterminate class="mt-4" />

        <v-table v-if="visibleScenes.length > 0" class="mt-4">
          <thead>
            <tr>
              <th>Название</th>
              <th>Статус</th>
              <th>Фаза</th>
              <th>Текущая</th>
              <th>Геометрия</th>
              <th>Состояние</th>
              <th>Обновлена</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="scene in visibleScenes" :key="scene.id">
              <td>
                <v-btn variant="text" class="px-0 text-none" @click="open(scene.id)">{{ scene.name }}</v-btn>
                <div class="text-caption text-medium-emphasis">{{ scene.description }}</div>
              </td>
              <td>
                <v-chip size="x-small" variant="tonal" :color="statusColor(scene)">
                  {{ GAME_SCENE_STATUS_LABELS[gameSceneStatusOf(scene.status)] }}
                </v-chip>
              </td>
              <td>
                <v-chip size="x-small" variant="text">{{ GAME_SCENE_PHASE_LABELS[scene.status] }}</v-chip>
              </td>
              <td>
                <v-icon v-if="scene.isCurrent" icon="mdi-check-circle" color="primary" size="18" />
                <span v-else class="text-medium-emphasis">—</span>
              </td>
              <td>{{ scene.geometryVersion }}</td>
              <td>{{ scene.stateVersion }}</td>
              <td class="text-medium-emphasis">{{ formatDate(scene.updatedAt) }}</td>
              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="canMakeCurrent(scene)"
                  size="small"
                  variant="text"
                  :loading="currentLoadingId === scene.id"
                  @click="makeCurrent(scene)"
                >
                  Сделать текущей
                </v-btn>
                <v-btn size="small" variant="tonal" @click="open(scene.id)">Открыть</v-btn>
              </td>
            </tr>
          </tbody>
        </v-table>

        <v-alert v-else-if="!loading" type="info" variant="tonal" class="mt-4">
          Пока нет сцен. Создайте первую из локации.
        </v-alert>

        <div v-if="scenes.length > visibleScenes.length" class="text-caption text-medium-emphasis mt-3">
          Показано {{ visibleScenes.length }} из {{ scenes.length }}
        </div>
      </v-card-text>
    </v-card>

    <GameSceneCreateDialog
      v-model="createOpen"
      :locations="locations"
      :loading="locationsLoading || creating"
      :error="locationsError"
      @create="createScene"
    />
  </div>
</template>
