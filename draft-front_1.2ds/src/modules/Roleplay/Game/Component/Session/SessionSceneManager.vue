<script setup lang="ts">
import { computed, ref, toRef, watch } from 'vue';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { SceneStatusAction } from '@/modules/Roleplay/Game/Composables/useGameSceneManager';
import { useGameSceneManager } from '@/modules/Roleplay/Game/Composables/useGameSceneManager';

const props = defineProps<{
  open: boolean;
  scenes: GameSceneSummary[];
  previewSceneId: number | null;
  currentScene: GameSceneSummary | null;
  canEdit: boolean;
  busy: boolean;
  error: string | null;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  preview: [scene: GameSceneSummary];
  start: [scene: GameSceneSummary];
  setPhase: [scene: GameSceneSummary, phase: GameScenePhase];
  updateGrid: [scene: GameSceneSummary, patch: { showGrid: boolean; snapToGrid: boolean }];
  refresh: [];
}>();

const scenes = toRef(props, 'scenes');
const previewSceneId = toRef(props, 'previewSceneId');
const currentSceneId = computed(() => props.currentScene?.id ?? null);
const canEdit = computed(() => props.canEdit);

const {
  query,
  filter,
  filtered,
  filterOptions,
  phaseLabel,
  phaseColor,
  statusActions,
  canStart,
  isCurrent,
  isPreview,
} = useGameSceneManager({ scenes, previewSceneId, currentSceneId, canEdit });

const settingsScene = ref<GameSceneSummary | null>(null);
const settingsOpen = ref(false);
const gridShow = ref(true);
const gridSnap = ref(true);
/** Запуск при идущей текущей сцене спрашивает подтверждение. */
const conflictScene = ref<GameSceneSummary | null>(null);
const conflictOpen = ref(false);

watch(
  () => props.open,
  (open) => {
    if (open) {
      query.value = '';
      emit('refresh');
    }
  },
);

function openSettings(scene: GameSceneSummary): void {
  settingsScene.value = scene;
  gridShow.value = scene.showGrid;
  gridSnap.value = scene.snapToGrid;
  settingsOpen.value = true;
}

function saveSettings(): void {
  const scene = props.scenes.find((item) => item.id === settingsScene.value?.id);
  if (scene !== null && scene !== undefined) {
    emit('updateGrid', scene, { showGrid: gridShow.value, snapToGrid: gridSnap.value });
  }
  settingsOpen.value = false;
}

function onStatusAction(scene: GameSceneSummary, action: SceneStatusAction): void {
  emit('setPhase', scene, action.phase);
}

/** Запуск новой сцены при идущей текущей: сначала предупреждение. */
function requestStart(scene: GameSceneSummary): void {
  const running = props.currentScene;
  if (running !== null && running.id !== scene.id && running.status === 'active') {
    conflictScene.value = scene;
    conflictOpen.value = true;

    return;
  }
  emit('start', scene);
}

function confirmStart(): void {
  const scene = conflictScene.value;
  conflictOpen.value = false;
  if (scene !== null) emit('start', scene);
}
</script>

<template>
  <v-dialog :model-value="props.open" max-width="780" scrollable @update:model-value="emit('update:open', $event)">
    <v-card>
      <v-card-title class="d-flex align-center ga-2">
        <v-icon size="20">mdi-tune-variant</v-icon>
        <span>Управление сценами</span>
        <v-spacer />
        <v-btn
          icon="mdi-close"
          size="small"
          variant="text"
          aria-label="Закрыть управление сценами"
          @click="emit('update:open', false)"
        />
      </v-card-title>

      <v-card-text>
        <v-alert v-if="props.error" type="error" variant="tonal" density="compact" class="mb-3">
          {{ props.error }}
        </v-alert>

        <v-text-field
          v-model="query"
          density="compact"
          variant="outlined"
          prepend-inner-icon="mdi-magnify"
          placeholder="Поиск по названию"
          hide-details
          clearable
          class="mb-3"
        />

        <v-chip-group v-model="filter" mandatory selected-class="text-primary" class="mb-2">
          <v-chip
            v-for="option in filterOptions"
            :key="option.value"
            :value="option.value"
            size="small"
            variant="tonal"
          >
            {{ option.label }}
            <span class="ml-1 text-medium-emphasis">{{ option.count }}</span>
          </v-chip>
        </v-chip-group>

        <div v-if="filtered.length === 0" class="text-medium-emphasis text-center py-8">
          {{ props.scenes.length === 0 ? 'В игре пока нет сцен.' : 'Ничего не найдено.' }}
        </div>

        <v-list v-else lines="two" density="compact">
          <v-list-item v-for="scene in filtered" :key="scene.id">
            <template #prepend>
              <v-icon size="20" class="mr-2">mdi-floor-plan</v-icon>
            </template>

            <v-list-item-title class="d-flex align-center flex-wrap ga-1">
              <span>{{ scene.name }}</span>
              <v-chip v-if="isCurrent(scene)" size="x-small" color="primary" variant="tonal">текущая</v-chip>
              <v-chip v-else-if="isPreview(scene)" size="x-small" variant="tonal">просмотр</v-chip>
            </v-list-item-title>
            <v-list-item-subtitle>
              {{ scene.description || 'Без описания' }}
            </v-list-item-subtitle>

            <template #append>
              <div class="d-flex align-center ga-1">
                <v-menu v-if="statusActions(scene).length > 0" location="bottom end">
                  <template #activator="{ props: menuProps }">
                    <v-chip
                      v-bind="menuProps"
                      size="small"
                      variant="tonal"
                      :color="phaseColor(scene)"
                      :disabled="props.busy"
                      class="mr-1"
                    >
                      {{ phaseLabel(scene) }}
                      <v-icon end size="14">mdi-menu-down</v-icon>
                    </v-chip>
                  </template>
                  <v-list density="compact">
                    <v-list-item
                      v-for="action in statusActions(scene)"
                      :key="action.phase"
                      :title="action.label"
                      @click="onStatusAction(scene, action)"
                    />
                  </v-list>
                </v-menu>
                <v-chip v-else size="small" variant="tonal" :color="phaseColor(scene)" class="mr-1">
                  {{ phaseLabel(scene) }}
                </v-chip>

                <v-btn
                  v-if="canStart(scene)"
                  icon="mdi-play"
                  size="small"
                  variant="flat"
                  color="primary"
                  :disabled="props.busy"
                  :aria-label="`Запустить сцену «${scene.name}»`"
                  @click="requestStart(scene)"
                >
                  <v-tooltip activator="parent" location="top">Запустить</v-tooltip>
                </v-btn>
                <v-btn
                  v-if="!isCurrent(scene) && !isPreview(scene)"
                  icon="mdi-eye-outline"
                  size="small"
                  variant="text"
                  :aria-label="`Открыть сцену «${scene.name}» для просмотра`"
                  @click="emit('preview', scene)"
                >
                  <v-tooltip activator="parent" location="top">Просмотр</v-tooltip>
                </v-btn>
                <v-btn
                  v-if="props.canEdit"
                  icon="mdi-cog-outline"
                  size="small"
                  variant="text"
                  :aria-label="`Настройки сцены «${scene.name}»`"
                  @click="openSettings(scene)"
                >
                  <v-tooltip activator="parent" location="top">Сетка и привязка</v-tooltip>
                </v-btn>
              </div>
            </template>
          </v-list-item>
        </v-list>
      </v-card-text>
    </v-card>

    <v-dialog v-model="settingsOpen" max-width="420">
      <v-card>
        <v-card-title class="text-body-1">Настройки сцены</v-card-title>
        <v-card-text class="d-flex flex-column ga-2">
          <div class="text-caption text-medium-emphasis">{{ settingsScene?.name }}</div>
          <v-switch v-model="gridShow" label="Показывать сетку" density="compact" color="primary" hide-details />
          <v-switch
            v-model="gridSnap"
            label="Привязывать фигуры к сетке"
            density="compact"
            color="primary"
            hide-details
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="settingsOpen = false">Отмена</v-btn>
          <v-btn color="primary" variant="tonal" :loading="props.busy" @click="saveSettings">Сохранить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="conflictOpen" max-width="460">
      <v-card>
        <v-card-title>Сцена уже идёт</v-card-title>
        <v-card-text>
          Сейчас идёт сцена «{{ props.currentScene?.name }}». Запустить «{{ conflictScene?.name }}» и сделать её
          текущей?
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="conflictOpen = false">Отмена</v-btn>
          <v-btn color="primary" variant="tonal" @click="confirmStart">Запустить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-dialog>
</template>
