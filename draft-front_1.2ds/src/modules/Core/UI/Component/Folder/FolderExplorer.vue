<script setup lang="ts">
import { computed, ref } from 'vue';
import FileExplorer from '@/modules/Core/UI/Component/FileExplorer/FileExplorer.vue';
import FolderDialog from '@/modules/Core/UI/Component/Folder/FolderDialog.vue';
import type { Folder } from '@/modules/Core/UI/Dto/Folder/Folder';
import type { FolderVisibility } from '@/modules/Core/UI/Dto/Folder/FolderVisibility';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerFolder } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFolder';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import { folderTreeService } from '@/modules/Core/UI/Service/Instance/folderTreeService';

/** Проводник папок: общий FileExplorer + доменные диалоги и перенос. */
const props = withDefaults(
  defineProps<{
    folders: Folder[];
    files: ExplorerFile[];
    counts: Record<string, number>;
    activeCode: string | null;
    canManage: boolean;
    labels: ExplorerLabels;
    /** Отступ панели инструментов от краёв карточки. */
    toolbarInset?: boolean;
    /** Пользователь может перетаскивать строки для смены порядка внутри папки. */
    canReorderFiles?: boolean;
    /** Идентификаторы выбранных файлов: подсветка primary в read-only режиме выбора. */
    selectedIds?: string[];
    /** Коды папок для показа; null — все. Дерево и диалоги остаются полными. */
    visibleCodes?: string[] | null;
    /** Показывать флаг видимости папки в диалоге. */
    showFolderVisibility?: boolean;
    /** Набор иконок папки; по умолчанию общий. */
    icons?: { title: string; value: string }[];
    /** Подписи видимости; по умолчанию общие. */
    visibilityOptions?: { value: FolderVisibility; title: string }[];
  }>(),
  {
    toolbarInset: true,
    canReorderFiles: true,
    selectedIds: () => [],
    visibleCodes: null,
    showFolderVisibility: false,
    icons: undefined,
    visibilityOptions: undefined,
  },
);

const emit = defineEmits<{
  'folder-change': [code: string | null];
  move: [fileId: string, folderCode: string];
  reorder: [sourceId: string, targetId: string, placement: 'before' | 'after'];
  openFile: [fileId: string];
  requestMoveFile: [fileId: string];
  'save-folders': [folders: Folder[]];
}>();

const dialogOpen = ref(false);
const mode = ref<'create' | 'edit'>('create');
const editingCode = ref<string | null>(null);
const editingFolder = computed(() => props.folders.find((folder) => folder.code === editingCode.value) ?? null);

const explorerFolders = computed<ExplorerFolder[]>(() => {
  const visible = props.visibleCodes ?? null;
  const folders = folderTreeService.toExplorerFolders(props.folders, props.counts);

  return visible === null ? folders : folders.filter((folder) => visible.includes(folder.code));
});
const parentOptions = computed(() => {
  const excluded = editingFolder.value
    ? folderTreeService.descendantCodes(props.folders, editingFolder.value.code)
    : [];
  const options = props.folders
    .filter((folder) => !excluded.includes(folder.code))
    .map((folder) => ({ value: folder.code, title: folderTreeService.path(props.folders, folder.code) }))
    .sort((left, right) => left.title.localeCompare(right.title));

  return [{ value: '', title: '— Без папки —' }, ...options];
});
const parentPath = computed(() => {
  if (editingFolder.value) return folderTreeService.path(props.folders, editingFolder.value.code);
  if (props.activeCode === null || props.activeCode === '') return '';

  return folderTreeService.path(props.folders, props.activeCode);
});
const removeBlocked = computed(() =>
  editingFolder.value && folderTreeService.childCodes(props.folders, editingFolder.value.code).length > 0
    ? 'Сначала удалите вложенные папки'
    : null,
);

/** Открывает создание папки. */
function openCreate(): void {
  if (!props.canManage) return;
  mode.value = 'create';
  editingCode.value = null;
  dialogOpen.value = true;
}

/** Открывает правку папки. */
function openEdit(code: string): void {
  if (!props.canManage) return;
  mode.value = 'edit';
  editingCode.value = code;
  dialogOpen.value = true;
}

/** Применяет диалог к дереву и отдаёт новое дерево. */
function onSave(payload: {
  code: string;
  name: string;
  description: string;
  icon: string;
  parentCode: string;
  visibility: FolderVisibility;
}): void {
  const next =
    mode.value === 'create'
      ? folderTreeService.add(props.folders, { ...payload, sortOrder: 0 })
      : editingCode.value !== null
        ? folderTreeService.update(props.folders, editingCode.value, payload)
        : props.folders;
  emit('save-folders', next);
  dialogOpen.value = false;
}

/** Удаляет папку без потомков. */
function onRemove(): void {
  if (editingCode.value === null) return;
  emit('save-folders', folderTreeService.remove(props.folders, editingCode.value));
  dialogOpen.value = false;
}

/** Переносит файл в папку. */
function onMove(fileId: string, folderCode: string | null): void {
  emit('move', fileId, folderCode ?? '');
}

/** Переставляет файл внутри папки. */
function onReorder(sourceId: string, targetId: string, placement: 'before' | 'after'): void {
  emit('reorder', sourceId, targetId, placement);
}

/** Открывает файл. */
function onOpen(file: ExplorerFile): void {
  emit('openFile', file.id);
}

/** Запрашивает перенос файла диалогом. */
function onRequestMove(file: ExplorerFile): void {
  emit('requestMoveFile', file.id);
}

/** Перетаскивает папку в новое место дерева. */
function onDropFolder(sourceCode: string, targetCode: string | null, placement: TreeDropPlacement): void {
  const target = targetCode ?? '';
  const next =
    target === ''
      ? folderTreeService.update(props.folders, sourceCode, { parentCode: '' })
      : folderTreeService.drop(props.folders, sourceCode, target, placement);
  emit('save-folders', next);
}
</script>

<template>
  <FileExplorer
    :folders="explorerFolders"
    :files="props.files"
    :active-code="props.activeCode"
    :labels="props.labels"
    :can-write="props.canManage"
    :can-drag-folders="true"
    :can-reorder-files="props.canReorderFiles"
    :can-remove-files="false"
    :toolbar-inset="props.toolbarInset"
    :selected-ids="props.selectedIds"
    root-drop-code=""
    @update:active-code="emit('folder-change', $event)"
    @request-create-folder="openCreate"
    @request-edit-folder="openEdit($event.code)"
    @open-file="onOpen"
    @request-move-file="onRequestMove"
    @drop-file-into-folder="onMove"
    @reorder-file="onReorder"
    @drop-folder="onDropFolder"
  >
    <template #file-icon="{ file }">
      <slot name="file-icon" :file="file" />
    </template>
    <template #file-extra="{ file }">
      <slot name="file-extra" :file="file" />
    </template>
    <template #file-actions="{ file }">
      <slot name="file-actions" :file="file" />
    </template>
  </FileExplorer>

  <FolderDialog
    v-if="props.canManage"
    v-model:open="dialogOpen"
    :mode="mode"
    :folder="editingFolder"
    :parent-code="props.activeCode ?? ''"
    :parent-path="parentPath"
    :parent-options="parentOptions"
    :existing-codes="props.folders.map((folder) => folder.code)"
    :remove-blocked="removeBlocked"
    :icons="props.icons"
    :show-visibility="props.showFolderVisibility"
    :visibility-options="props.visibilityOptions"
    @save="onSave"
    @remove="onRemove"
  />
</template>
