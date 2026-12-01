<script setup lang="ts">
import { computed, ref } from 'vue';
import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerFolder } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFolder';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import { FileExplorerDropService } from '@/modules/Core/UI/Service/FileExplorerDropService';
import { useFileDragGhost } from '@/modules/Core/UI/Composables/useFileDragGhost';

const props = withDefaults(
  defineProps<{
    folders: ExplorerFolder[];
    files: ExplorerFile[];
    activeCode: string | null;
    labels: ExplorerLabels;
    canWrite: boolean;
    /** Перетаскивание папок меняет их порядок и вложенность. */
    canDragFolders?: boolean;
    /** Перетаскивание файлов меняет порядок в папке, а не только принадлежность. */
    canReorderFiles?: boolean;
    canRemoveFiles?: boolean;
    /** Корень дерева: null у бестиария, '' у NPC. */
    rootDropCode?: string | null;
    /** Отступ панели инструментов от краёв карточки. */
    toolbarInset?: boolean;
    /** Файлы, подсвеченные цветом primary (выбор без перетаскивания). */
    selectedIds?: string[];
  }>(),
  {
    canDragFolders: false,
    canReorderFiles: false,
    canRemoveFiles: true,
    rootDropCode: null,
    toolbarInset: false,
    selectedIds: () => [],
  },
);

const emit = defineEmits<{
  'update:activeCode': [code: string | null];
  openFile: [file: ExplorerFile];
  requestMoveFile: [file: ExplorerFile];
  removeFile: [file: ExplorerFile];
  requestCreateFolder: [];
  requestEditFolder: [folder: ExplorerFolder];
  dropFolder: [sourceCode: string, targetCode: string | null, placement: TreeDropPlacement];
  dropFileIntoFolder: [fileId: string, folderCode: string | null];
  reorderFile: [fileId: string, targetId: string, placement: 'before' | 'after'];
}>();

const service = new FileExplorerDropService();
const ghost = useFileDragGhost();
const dragKind = ref<'folder' | 'file' | null>(null);
const dragCode = ref<string | null>(null);
const dropTarget = ref<string | null | undefined>(undefined);
const folderPlacement = ref<TreeDropPlacement | null>(null);
const filePlacement = ref<'before' | 'after' | null>(null);

const active = computed({
  get: () => props.activeCode,
  set: (value: string | null) => emit('update:activeCode', value),
});
const byCode = computed(() => new Map(props.folders.map((folder) => [folder.code, folder])));
const path = computed<ExplorerFolder[]>(() => {
  const result: ExplorerFolder[] = [];
  const visited = new Set<string>();
  let code = props.activeCode;
  while (code !== null && code !== props.rootDropCode && !visited.has(code)) {
    visited.add(code);
    const folder = byCode.value.get(code);
    if (!folder) break;
    result.unshift(folder);
    code = folder.parentCode;
  }

  return result;
});
const parentCode = computed<string | null>(() => {
  if (props.activeCode === null) return null;
  if (props.activeCode === props.rootDropCode) return null;

  return byCode.value.get(props.activeCode)?.parentCode ?? null;
});
const childFolders = computed<ExplorerFolder[]>(() =>
  props.folders
    .filter((folder) => folder.parentCode === (props.activeCode ?? props.rootDropCode))
    .slice()
    .sort((left, right) => left.sortOrder - right.sortOrder || left.name.localeCompare(right.name)),
);
const sortedFiles = computed<ExplorerFile[]>(() =>
  props.files.slice().sort((left, right) => left.sortOrder - right.sortOrder || left.id.localeCompare(right.id)),
);
const emptyText = computed(() =>
  props.files.length === 0 && childFolders.value.length === 0 ? props.labels.emptyText : '',
);
const selectedSet = computed(() => new Set(props.selectedIds));

function isSelected(id: string): boolean {
  return selectedSet.value.has(id);
}

function goUp(): void {
  active.value = parentCode.value;
}

function isFolderTarget(code: string): boolean {
  return dropTarget.value === code && (folderPlacement.value === null || folderPlacement.value === 'child');
}

function isFolderBefore(code: string): boolean {
  return dropTarget.value === code && folderPlacement.value === 'before';
}

function isFolderAfter(code: string): boolean {
  return dropTarget.value === code && folderPlacement.value === 'after';
}

function isFileBefore(id: string): boolean {
  return dropTarget.value === `file:${id}` && filePlacement.value === 'before';
}

function isFileAfter(id: string): boolean {
  return dropTarget.value === `file:${id}` && filePlacement.value === 'after';
}

function onFolderDragStart(event: DragEvent, folder: ExplorerFolder): void {
  if (!props.canWrite || !props.canDragFolders) {
    event.preventDefault();

    return;
  }
  dragKind.value = 'folder';
  dragCode.value = folder.code;
  ghost.start(event, folder.name, `folder:${folder.code}`);
}

function onFileDragStart(event: DragEvent, file: ExplorerFile): void {
  if (!props.canWrite) {
    event.preventDefault();

    return;
  }
  dragKind.value = 'file';
  dragCode.value = file.id;
  ghost.start(event, file.name, `file:${file.id}`);
}

function onDragEnd(): void {
  dragKind.value = null;
  dragCode.value = null;
  dropTarget.value = undefined;
  folderPlacement.value = null;
  filePlacement.value = null;
  ghost.end();
}

/** Идентификатор файла, пришедшего извне conducts (например, из списка NPC). */
function externalDragCode(event: DragEvent): string | null {
  if (dragCode.value !== null) return dragCode.value;
  const raw = event.dataTransfer?.getData('text/plain') ?? '';
  if (raw !== '') return raw;

  // getData во время dragover недоступен в части браузеров — подсвечиваем по типу данных.
  return event.dataTransfer?.types.includes('text/plain') ? 'external' : null;
}

function onFolderDragOver(event: DragEvent, code: string, childOnly = false): void {
  if (!props.canWrite) return;
  const source = dragCode.value ?? externalDragCode(event);
  if (source === null || source === code) return;
  if (dragKind.value === 'file' || dragCode.value === null) {
    dropTarget.value = code;
    folderPlacement.value = null;

    return;
  }
  if (!props.canDragFolders) return;
  dropTarget.value = code;
  folderPlacement.value = childOnly ? 'child' : service.folderPlacement(service.ratio(event));
}

function onFileDragOver(event: DragEvent, file: ExplorerFile): void {
  if (!props.canWrite || !props.canReorderFiles || dragKind.value !== 'file' || dragCode.value === file.id) return;
  dropTarget.value = `file:${file.id}`;
  filePlacement.value = service.filePlacement(service.ratio(event));
}

function onRootDragOver(event: DragEvent, code: string | null): void {
  if (!props.canWrite || (dragCode.value === null && externalDragCode(event) === null)) return;
  dropTarget.value = `root:${code ?? 'all'}`;
}

function isRootTarget(code: string | null): boolean {
  return dropTarget.value === `root:${code ?? 'all'}`;
}

function onFolderDrop(event: DragEvent, code: string): void {
  const source = dragCode.value ?? externalDragCode(event);
  const kind = dragCode.value === null ? 'file' : dragKind.value;
  const placement = folderPlacement.value;
  onDragEnd();
  if (!props.canWrite || source === null || source === code) return;
  if (kind === 'file') emit('dropFileIntoFolder', source, code);
  else if (placement !== null) emit('dropFolder', source, code, placement);
}

function onFileDrop(target: ExplorerFile): void {
  const source = dragCode.value;
  const placement = filePlacement.value ?? 'after';
  onDragEnd();
  if (!props.canWrite || source === null || source === target.id) return;
  emit('reorderFile', source, target.id, placement);
}

function onRootDrop(event: DragEvent, code: string | null): void {
  const source = dragCode.value ?? externalDragCode(event);
  const kind = dragCode.value === null ? 'file' : dragKind.value;
  onDragEnd();
  if (!props.canWrite || source === null) return;
  if (kind === 'file') emit('dropFileIntoFolder', source, code);
  else if (props.canDragFolders) emit('dropFolder', source, code, 'child');
}
</script>

<template>
  <div class="file-explorer">
    <div class="d-flex align-center flex-wrap ga-1 mb-2" :class="{ 'px-3 pt-3': toolbarInset }">
      <v-btn size="small" variant="text" prepend-icon="mdi-arrow-up" :disabled="activeCode === null" @click="goUp">
        Вверх
      </v-btn>
      <v-btn
        size="small"
        variant="text"
        class="file-crumb"
        :class="{ 'file-drop-target': isRootTarget(null) }"
        @click="active = null"
        @dragover.prevent="onRootDragOver($event, null)"
        @dragleave="dropTarget = undefined"
        @drop.prevent="onRootDrop($event, null)"
      >
        {{ labels.allLabel }}
      </v-btn>
      <template v-if="labels.rootLabel !== null && activeCode !== null">
        <v-icon size="small">mdi-chevron-right</v-icon>
        <v-btn
          size="small"
          variant="text"
          class="file-crumb"
          :class="{ 'file-drop-target': isRootTarget(rootDropCode) }"
          :disabled="activeCode === rootDropCode"
          @click="active = rootDropCode"
          @dragover.prevent="onRootDragOver($event, rootDropCode)"
          @dragleave="dropTarget = undefined"
          @drop.prevent="onRootDrop($event, rootDropCode)"
        >
          {{ labels.rootLabel }}
        </v-btn>
      </template>
      <template v-for="(crumb, index) in path" :key="crumb.code">
        <v-icon size="small">mdi-chevron-right</v-icon>
        <v-btn
          size="small"
          variant="text"
          class="file-crumb"
          :class="{ 'file-drop-target': isFolderTarget(crumb.code) }"
          :disabled="index === path.length - 1"
          @click="active = crumb.code"
          @dragover.prevent="onFolderDragOver($event, crumb.code, true)"
          @dragleave="dropTarget = undefined"
          @drop.prevent="onFolderDrop($event, crumb.code)"
        >
          {{ crumb.name }}
        </v-btn>
      </template>
      <v-spacer />
      <v-btn
        v-if="canWrite"
        size="small"
        variant="tonal"
        prepend-icon="mdi-folder-plus"
        @click="emit('requestCreateFolder')"
      >
        {{ labels.createLabel }}
      </v-btn>
      <slot name="toolbar-actions" />
    </div>

    <v-list density="compact" class="pa-0">
      <v-list-item
        v-for="folder in childFolders"
        :key="folder.code"
        class="file-row"
        :class="{
          'file-drop-target': isFolderTarget(folder.code),
          'file-drop-before': isFolderBefore(folder.code),
          'file-drop-after': isFolderAfter(folder.code),
        }"
        :draggable="canWrite && canDragFolders"
        @click="active = folder.code"
        @dragstart.stop="onFolderDragStart($event, folder)"
        @dragend.stop="onDragEnd"
        @dragover.prevent="onFolderDragOver($event, folder.code)"
        @dragleave="dropTarget = undefined"
        @drop.prevent="onFolderDrop($event, folder.code)"
      >
        <template #prepend>
          <v-icon v-if="canWrite && canDragFolders" class="file-row__handle">mdi-drag-vertical</v-icon>
          <v-icon :icon="folder.icon || 'mdi-folder'" />
        </template>
        <v-list-item-title>
          {{ folder.name }}
          <v-icon
            v-if="folder.badge"
            :icon="folder.badge"
            :title="folder.badgeTitle"
            size="14"
            class="ml-1 text-medium-emphasis"
          />
        </v-list-item-title>
        <v-list-item-subtitle>{{ folder.countLabel }}</v-list-item-subtitle>
        <template #append>
          <v-btn
            v-if="canWrite"
            icon="mdi-pencil-outline"
            size="small"
            variant="text"
            :title="labels.editLabel"
            @click.stop="emit('requestEditFolder', folder)"
          />
        </template>
      </v-list-item>

      <div
        v-for="file in sortedFiles"
        :key="file.id"
        class="file-row-shell"
        :draggable="canWrite"
        @dragstart.stop="onFileDragStart($event, file)"
        @dragend.stop="onDragEnd"
      >
        <v-list-item
          class="file-row"
          :class="{
            'file-row--selected': isSelected(file.id),
            'file-drop-before': isFileBefore(file.id),
            'file-drop-after': isFileAfter(file.id),
          }"
          @click="emit('openFile', file)"
          @dragover.prevent="onFileDragOver($event, file)"
          @dragleave="dropTarget = undefined"
          @drop.prevent="onFileDrop(file)"
        >
          <template #prepend>
            <v-icon v-if="canWrite" class="file-row__handle">mdi-drag-vertical</v-icon>
            <slot name="file-icon" :file="file">
              <v-icon>mdi-file-outline</v-icon>
            </slot>
          </template>
          <v-list-item-title class="d-flex align-center ga-2">
            <span>{{ file.name }}</span>
            <slot name="file-extra" :file="file" />
          </v-list-item-title>
          <v-list-item-subtitle v-if="file.subtitle">{{ file.subtitle }}</v-list-item-subtitle>
          <template #append>
            <v-btn
              v-if="canWrite"
              icon="mdi-folder-move-outline"
              size="small"
              variant="text"
              :title="labels.moveLabel"
              @click.stop="emit('requestMoveFile', file)"
            />
            <v-btn
              v-if="canWrite && canRemoveFiles"
              icon="mdi-delete"
              size="small"
              variant="text"
              :title="labels.deleteLabel"
              @click.stop="emit('removeFile', file)"
            />
            <slot name="file-actions" :file="file" />
          </template>
        </v-list-item>
      </div>
    </v-list>

    <div v-if="emptyText" class="text-medium-emphasis text-body-2 pa-4">{{ emptyText }}</div>
  </div>
</template>

<style scoped>
.file-row-shell {
  border-radius: 8px;
}

.file-row-shell[draggable='true'] .file-row__handle,
.file-row[draggable='true'] .file-row__handle {
  cursor: grab;
}

.file-row__handle {
  margin-right: 4px;
  opacity: 0.4;
}

.file-row {
  position: relative;
  cursor: pointer;
  border-radius: 8px;
}

.file-row--selected {
  background: rgba(var(--v-theme-primary), 0.14);
}

.file-row--selected .v-list-item-title {
  color: rgb(var(--v-theme-primary));
}

.file-crumb {
  text-transform: none;
}

.file-drop-target {
  background: rgba(var(--v-theme-primary), 0.1);
}

.file-drop-before::before,
.file-drop-after::after {
  position: absolute;
  right: 8px;
  left: 8px;
  height: 2px;
  border-radius: 2px;
  background: rgb(var(--v-theme-primary));
  content: '';
}

.file-drop-before::before {
  top: 0;
}

.file-drop-after::after {
  bottom: 0;
}
</style>
