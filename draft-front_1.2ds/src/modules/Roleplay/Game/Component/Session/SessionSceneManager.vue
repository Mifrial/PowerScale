<script setup lang="ts">
import { computed, ref, toRef, watch } from 'vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameBattlegroundPolicy } from '@/modules/Roleplay/Game/Dto/Scene/GameBattlegroundPolicy';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { SceneStatusAction } from '@/modules/Roleplay/Game/Composables/useGameSceneManager';
import { useGameSceneManager } from '@/modules/Roleplay/Game/Composables/useGameSceneManager';
import { sceneFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/sceneFolderTreeService';
import GameFolderExplorer from '@/modules/Roleplay/Game/Component/Folder/GameFolderExplorer.vue';

const props = defineProps<{
  open: boolean;
  scenes: GameSceneSummary[];
  folders: GameSceneFolder[];
  previewSceneId: number | null;
  /** Сцена, открытая в рабочей области: предлагать её просмотр бессмысленно. */
  activeSceneId: number | null;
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
  setPolicy: [scene: GameSceneSummary, policy: GameBattlegroundPolicy];
  updateFog: [scene: GameSceneSummary, patch: { fogEnabled?: boolean; fogUnknownZone?: boolean }];
  resetFog: [scene: GameSceneSummary];
  saveFolders: [folders: GameSceneFolder[]];
  moveScene: [scene: GameSceneSummary, folderCode: string];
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

const labels: ExplorerLabels = {
  allLabel: 'Все сцены',
  rootLabel: 'Без папки',
  createLabel: 'Новая папка',
  editLabel: 'Редактировать папку',
  moveLabel: 'Переместить в папку',
  deleteLabel: '',
  emptyText: 'В игре пока нет сцен.',
  searchEmptyText: 'Ничего не найдено',
};

/** '' — корень «Без папки» (по умолчанию), null — до выхода из всех папок. */
const activeFolderCode = ref<string | null>('');
const settingsScene = ref<GameSceneSummary | null>(null);
const settingsOpen = ref(false);
const gridShow = ref(true);
const gridSnap = ref(true);
/** Запуск при идущей текущей сцене спрашивает подтверждение. */
const conflictScene = ref<GameSceneSummary | null>(null);
const conflictOpen = ref(false);
const moveScene = ref<GameSceneSummary | null>(null);
const moveFolderCode = ref('');
const moveOpen = ref(false);

const folderCounts = computed<Record<string, number>>(() => {
  const counts: Record<string, number> = {};
  for (const scene of filtered.value) {
    counts[scene.folderCode] = (counts[scene.folderCode] ?? 0) + 1;
  }

  return counts;
});
const explorerFiles = computed<ExplorerFile[]>(() => {
  const active = activeFolderCode.value;

  return filtered.value
    .filter((scene) => active === null || scene.folderCode === active)
    .map((scene) => ({
      id: String(scene.id),
      name: scene.name,
      subtitle: scene.description || 'Без описания',
      folderCode: scene.folderCode,
      sortOrder: scene.id,
    }));
});
const folderOptions = computed(() => sceneFolderTreeService.selectOptions(props.folders));

watch(
  () => props.open,
  (open) => {
    if (open) {
      query.value = '';
      activeFolderCode.value = '';
      emit('refresh');
    }
  },
);
watch(
  () => props.folders,
  (folders) => {
    const active = activeFolderCode.value;
    if (active !== null && active !== '' && !folders.some((folder) => folder.code === active)) {
      activeFolderCode.value = '';
    }
  },
);

function sceneOfFile(file: ExplorerFile): GameSceneSummary | null {
  return sceneOfId(Number(file.id));
}

function sceneOfId(sceneId: number): GameSceneSummary | null {
  return props.scenes.find((scene) => scene.id === sceneId) ?? null;
}

function fileIsCurrent(file: ExplorerFile): boolean {
  const scene = sceneOfFile(file);

  return scene !== null && isCurrent(scene);
}

function fileIsPreview(file: ExplorerFile): boolean {
  const scene = sceneOfFile(file);

  return scene !== null && isPreview(scene);
}

function fileIsOpen(file: ExplorerFile): boolean {
  const scene = sceneOfFile(file);

  return scene !== null && scene.id === props.activeSceneId;
}

function fileIsAssisted(file: ExplorerFile): boolean {
  return sceneOfFile(file)?.battlegroundPolicy === 'assisted';
}

function filePhaseLabel(file: ExplorerFile): string {
  const scene = sceneOfFile(file);

  return scene === null ? '' : phaseLabel(scene);
}

function filePhaseColor(file: ExplorerFile): string | undefined {
  const scene = sceneOfFile(file);

  return scene === null ? undefined : phaseColor(scene);
}

function fileStatusActions(file: ExplorerFile): SceneStatusAction[] {
  const scene = sceneOfFile(file);

  return scene === null ? [] : statusActions(scene);
}

function fileCanStart(file: ExplorerFile): boolean {
  const scene = sceneOfFile(file);

  return scene !== null && canStart(scene);
}

function fileName(file: ExplorerFile): string {
  return sceneOfFile(file)?.name ?? file.name;
}

function onFileStatusAction(file: ExplorerFile, action: SceneStatusAction): void {
  const scene = sceneOfFile(file);
  if (scene !== null) onStatusAction(scene, action);
}

function openFileSettings(file: ExplorerFile): void {
  const scene = sceneOfFile(file);
  if (scene !== null) openSettings(scene);
}

function previewFile(file: ExplorerFile): void {
  const scene = sceneOfFile(file);
  if (scene !== null) emit('preview', scene);
}

function startFile(file: ExplorerFile): void {
  const scene = sceneOfFile(file);
  if (scene !== null) requestStart(scene);
}

/**
 * Настройки берём из свежего списка: после смены политики сервер перечитывает
 * сцену, а снимок, открытый в диалоге, уже устарел.
 */
const settingsSceneLive = computed<GameSceneSummary | null>(() => {
  const scene = settingsScene.value;
  if (scene === null) return null;

  return props.scenes.find((item) => item.id === scene.id) ?? scene;
});
const settingsPolicy = computed<GameBattlegroundPolicy>(() =>
  settingsSceneLive.value?.battlegroundPolicy === 'assisted' ? 'assisted' : 'freeform',
);
/** Политика меняется только в черновике, расстановке и активной сцене. */
const settingsPolicyEditable = computed(
  () => props.canEdit && !props.busy && (settingsSceneLive.value?.status ?? 'finished') !== 'finished',
);
/** Туман доступен только в проверяемой сцене и меняется сразу, не по «Сохранить». */
const settingsFogVisible = computed(() => settingsPolicy.value === 'assisted');
const settingsFogEditable = computed(() => settingsPolicyEditable.value && settingsFogVisible.value);
const settingsFogEnabled = computed(() => settingsSceneLive.value?.fogEnabled === true);
const settingsFogUnknownZone = computed(() => settingsSceneLive.value?.fogUnknownZone !== false);

function openSettings(scene: GameSceneSummary): void {
  settingsScene.value = scene;
  gridShow.value = scene.showGrid;
  gridSnap.value = scene.snapToGrid;
  settingsOpen.value = true;
}

/** Тумблер политики применяется сразу: это серверное состояние, а не поле формы. */
function onPolicyChange(value: unknown): void {
  const scene = settingsSceneLive.value;
  if (scene === null) return;
  emit('setPolicy', scene, value === true ? 'assisted' : 'freeform');
}

/** Туман — серверная настройка сцены: применяется сразу и поднимает версию. */
function onFogEnabledChange(value: unknown): void {
  const scene = settingsSceneLive.value;
  if (scene === null || !settingsFogEditable.value) return;
  emit('updateFog', scene, { fogEnabled: value === true });
}

function onFogUnknownZoneChange(value: unknown): void {
  const scene = settingsSceneLive.value;
  if (scene === null || !settingsFogEditable.value) return;
  emit('updateFog', scene, { fogUnknownZone: value === true });
}

function onResetFog(): void {
  const scene = settingsSceneLive.value;
  if (scene === null || !settingsFogEditable.value) return;
  emit('resetFog', scene);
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

function onFolderChange(code: string | null): void {
  activeFolderCode.value = code;
}

function onSaveFolders(folders: GameFolder[]): void {
  emit('saveFolders', folders);
}

function onMoveFile(fileId: string, folderCode: string): void {
  const scene = sceneOfId(Number(fileId));
  if (scene !== null) emit('moveScene', scene, folderCode);
}

function onPreviewFile(fileId: string): void {
  const scene = sceneOfId(Number(fileId));
  if (scene !== null) emit('preview', scene);
}

function openMove(fileId: string): void {
  const scene = sceneOfId(Number(fileId));
  if (scene === null) return;
  moveScene.value = scene;
  moveFolderCode.value = scene.folderCode;
  moveOpen.value = true;
}

function confirmMove(): void {
  if (moveScene.value !== null) emit('moveScene', moveScene.value, moveFolderCode.value);
  moveOpen.value = false;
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
  <v-dialog :model-value="props.open" max-width="860" scrollable @update:model-value="emit('update:open', $event)">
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

        <div v-if="filtered.length === 0 && query.trim() !== ''" class="text-medium-emphasis text-center py-4">
          Ничего не найдено.
        </div>

        <GameFolderExplorer
          :folders="props.folders"
          :files="explorerFiles"
          :counts="folderCounts"
          :active-code="activeFolderCode"
          :can-manage="props.canEdit"
          :labels="labels"
          :toolbar-inset="false"
          :can-reorder-files="false"
          @folder-change="onFolderChange"
          @move="onMoveFile"
          @open-file="onPreviewFile"
          @request-move-file="openMove"
          @save-folders="onSaveFolders"
        >
          <template #file-icon>
            <v-icon size="20">mdi-floor-plan</v-icon>
          </template>
          <template #file-extra="{ file }">
            <v-chip v-if="fileIsCurrent(file)" size="x-small" color="primary" variant="tonal">текущая</v-chip>
            <v-chip v-else-if="fileIsPreview(file)" size="x-small" variant="tonal">просмотр</v-chip>
            <v-chip v-if="fileIsAssisted(file)" size="x-small" color="info" variant="tonal">проверяемая</v-chip>
          </template>
          <template #file-actions="{ file }">
            <div class="d-flex align-center ga-1">
              <v-menu v-if="fileStatusActions(file).length > 0" location="bottom end">
                <template #activator="{ props: menuProps }">
                  <v-chip
                    v-bind="menuProps"
                    size="small"
                    variant="tonal"
                    :color="filePhaseColor(file)"
                    :disabled="props.busy"
                    class="mr-1"
                    @click.stop
                  >
                    {{ filePhaseLabel(file) }}
                    <v-icon end size="14">mdi-menu-down</v-icon>
                  </v-chip>
                </template>
                <v-list density="compact">
                  <v-list-item
                    v-for="action in fileStatusActions(file)"
                    :key="action.phase"
                    :title="action.label"
                    @click="onFileStatusAction(file, action)"
                  />
                </v-list>
              </v-menu>
              <v-chip v-else size="small" variant="tonal" :color="filePhaseColor(file)" class="mr-1">
                {{ filePhaseLabel(file) }}
              </v-chip>

              <v-btn
                v-if="fileCanStart(file)"
                icon="mdi-play"
                size="small"
                variant="flat"
                color="primary"
                :disabled="props.busy"
                :aria-label="`Запустить сцену «${fileName(file)}»`"
                @click.stop="startFile(file)"
              >
                <v-icon>mdi-play</v-icon>
                <v-tooltip activator="parent" location="top">Запустить</v-tooltip>
              </v-btn>
              <v-btn
                v-if="!fileIsCurrent(file) && !fileIsPreview(file) && !fileIsOpen(file)"
                icon="mdi-eye-outline"
                size="small"
                variant="text"
                :aria-label="`Открыть сцену «${fileName(file)}» для просмотра`"
                @click.stop="previewFile(file)"
              >
                <v-icon>mdi-eye-outline</v-icon>
                <v-tooltip activator="parent" location="top">Просмотр</v-tooltip>
              </v-btn>
              <v-btn
                v-if="props.canEdit"
                icon="mdi-cog-outline"
                size="small"
                variant="text"
                :aria-label="`Настройки сцены «${fileName(file)}»`"
                @click.stop="openFileSettings(file)"
              >
                <v-icon>mdi-cog-outline</v-icon>
                <v-tooltip activator="parent" location="top">Сетка и привязка</v-tooltip>
              </v-btn>
            </div>
          </template>
        </GameFolderExplorer>
      </v-card-text>
    </v-card>

    <v-dialog v-model="settingsOpen" max-width="420">
      <v-card>
        <v-card-title class="text-body-1">Настройки сцены</v-card-title>
        <v-card-text class="d-flex flex-column ga-2">
          <div class="text-caption text-medium-emphasis">{{ settingsScene?.name }}</div>
          <v-alert v-if="props.error" type="error" variant="tonal" density="compact">
            {{ props.error }}
          </v-alert>
          <div class="text-subtitle-2 mt-1">Политика сцены</div>
          <v-switch
            :model-value="settingsPolicy === 'assisted'"
            label="Проверяемая сцена"
            density="compact"
            color="primary"
            hide-details
            :disabled="!settingsPolicyEditable"
            @update:model-value="onPolicyChange"
          />
          <div class="text-caption text-medium-emphasis">
            Выключено — свободный перенос. Включено — движение по правилам: клетки, ОД и поворот. Если расстановка
            мешает движению, покажем список конфликтов.
          </div>
          <div v-if="settingsSceneLive?.status === 'finished'" class="text-caption text-medium-emphasis">
            В завершённой сцене политику менять нельзя.
          </div>
          <template v-if="settingsFogVisible">
            <v-divider class="my-1" />
            <div class="text-subtitle-2">Туман войны</div>
            <v-switch
              :model-value="settingsFogEnabled"
              label="Туман войны"
              density="compact"
              color="primary"
              hide-details
              :disabled="!settingsFogEditable"
              @update:model-value="onFogEnabledChange"
            />
            <v-switch
              :model-value="settingsFogUnknownZone"
              label="Скрывать неизвестную зону"
              density="compact"
              color="primary"
              hide-details
              :disabled="!settingsFogEditable || !settingsFogEnabled"
              @update:model-value="onFogUnknownZoneChange"
            />
            <v-btn
              variant="tonal"
              size="small"
              prepend-icon="mdi-refresh"
              :disabled="!settingsFogEditable || !settingsFogEnabled"
              :loading="props.busy"
              @click="onResetFog"
            >
              Сбросить разведанное
            </v-btn>
            <div class="text-caption text-medium-emphasis">
              Применяется сразу. Ведущий видит всю сцену, пока не выключит личную настройку «Видеть всё» в настройках
              сцены.
            </div>
          </template>
          <v-divider class="my-1" />
          <div class="text-subtitle-2">Сетка</div>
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

    <v-dialog v-model="moveOpen" max-width="420">
      <v-card>
        <v-card-title class="text-body-1">Переместить сцену</v-card-title>
        <v-card-text class="d-flex flex-column ga-2">
          <div class="text-caption text-medium-emphasis">{{ moveScene?.name }}</div>
          <v-select
            v-model="moveFolderCode"
            :items="folderOptions"
            item-title="label"
            item-value="value"
            label="Папка"
            variant="outlined"
            density="comfortable"
            hide-details
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="moveOpen = false">Отмена</v-btn>
          <v-btn color="primary" variant="tonal" :loading="props.busy" @click="confirmMove">Переместить</v-btn>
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
