<script setup lang="ts">
import { computed, ref } from 'vue';
import FileExplorer from '@/modules/Core/UI/Component/FileExplorer/FileExplorer.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerFolder } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFolder';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import { npcFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/npcFolderTreeService';
import NpcFolderDialog from '@/modules/Roleplay/Game/Component/Detail/NpcFolderDialog.vue';

/** Проводник папок НПС: общий FileExplorer + доменные диалоги и перенос. */
const props = defineProps<{
  folders: GameNpcFolder[];
  files: ExplorerFile[];
  counts: Record<string, number>;
  activeCode: string | null;
  canManage: boolean;
  /** Идентификаторы выбранных файлов: подсветка primary в read-only режиме выбора. */
  selectedIds?: string[];
  /** Коды папок для показа; null — все. Дерево и диалоги остаются полными. */
  visibleCodes?: string[] | null;
}>();

const emit = defineEmits<{
  'folder-change': [code: string | null];
  move: [npcId: number, folderCode: string];
  reorder: [sourceId: number, targetId: number, placement: 'before' | 'after'];
  openFile: [fileId: string];
  requestMoveFile: [fileId: string];
  'save-folders': [folders: GameNpcFolder[]];
}>();

const dialogOpen = ref(false);
const mode = ref<'create' | 'edit'>('create');
const editingCode = ref<string | null>(null);
const editingFolder = computed(() => props.folders.find((folder) => folder.code === editingCode.value) ?? null);

const explorerFolders = computed<ExplorerFolder[]>(() => {
  const visible = props.visibleCodes ?? null;
  const folders = npcFolderTreeService.toExplorerFolders(props.folders, props.counts);

  return visible === null ? folders : folders.filter((folder) => visible.includes(folder.code));
});
const labels = computed<ExplorerLabels>(() => ({
  allLabel: 'Все NPC',
  rootLabel: 'Без папки',
  createLabel: 'Новая папка',
  editLabel: 'Редактировать папку',
  moveLabel: 'Переместить в папку',
  deleteLabel: '',
  emptyText: '',
  searchEmptyText: 'Ничего не найдено',
}));
const parentOptions = computed(() => {
  const excluded = editingFolder.value
    ? npcFolderTreeService.descendantCodes(props.folders, editingFolder.value.code)
    : [];
  const options = props.folders
    .filter((folder) => !excluded.includes(folder.code))
    .map((folder) => ({ value: folder.code, title: npcFolderTreeService.path(props.folders, folder.code) }))
    .sort((left, right) => left.title.localeCompare(right.title));

  return [{ value: '', title: '— Без папки —' }, ...options];
});
const parentPath = computed(() => {
  if (editingFolder.value) return npcFolderTreeService.path(props.folders, editingFolder.value.code);
  if (props.activeCode === null || props.activeCode === '') return '';

  return npcFolderTreeService.path(props.folders, props.activeCode);
});
const removeBlocked = computed(() =>
  editingFolder.value && npcFolderTreeService.childCodes(props.folders, editingFolder.value.code).length > 0
    ? 'Сначала удалите вложенные папки'
    : null,
);

function openCreate(): void {
  if (!props.canManage) return;
  mode.value = 'create';
  editingCode.value = null;
  dialogOpen.value = true;
}

function openEdit(code: string): void {
  if (!props.canManage) return;
  mode.value = 'edit';
  editingCode.value = code;
  dialogOpen.value = true;
}

function onSave(payload: { code: string; name: string; description: string; icon: string; parentCode: string }): void {
  const next =
    mode.value === 'create'
      ? npcFolderTreeService.add(props.folders, { ...payload, sortOrder: 0 })
      : editingCode.value !== null
        ? npcFolderTreeService.update(props.folders, editingCode.value, payload)
        : props.folders;
  emit('save-folders', next);
  dialogOpen.value = false;
}

function onRemove(): void {
  if (editingCode.value === null) return;
  emit('save-folders', npcFolderTreeService.remove(props.folders, editingCode.value));
  dialogOpen.value = false;
}

function npcIdOf(fileId: string): number | null {
  const npcId = Number(fileId);
  if (fileId.startsWith('batch:') || !Number.isInteger(npcId) || npcId <= 0) return null;

  return npcId;
}

function onMove(fileId: string, folderCode: string | null): void {
  const npcId = npcIdOf(fileId);
  if (npcId !== null) emit('move', npcId, folderCode ?? '');
}

function onReorder(sourceId: string, targetId: string, placement: 'before' | 'after'): void {
  const source = npcIdOf(sourceId);
  const target = npcIdOf(targetId);
  if (source !== null && target !== null) emit('reorder', source, target, placement);
}

function onOpen(file: ExplorerFile): void {
  emit('openFile', file.id);
}

function onRequestMove(file: ExplorerFile): void {
  if (npcIdOf(file.id) !== null) emit('requestMoveFile', file.id);
}

function onDropFolder(sourceCode: string, targetCode: string | null, placement: TreeDropPlacement): void {
  const target = targetCode ?? '';
  const next =
    target === ''
      ? npcFolderTreeService.update(props.folders, sourceCode, { parentCode: '' })
      : npcFolderTreeService.drop(props.folders, sourceCode, target, placement);
  emit('save-folders', next);
}
</script>

<template>
  <FileExplorer
    :folders="explorerFolders"
    :files="props.files"
    :active-code="props.activeCode"
    :labels="labels"
    :can-write="props.canManage"
    :can-drag-folders="true"
    :can-reorder-files="true"
    :can-remove-files="false"
    :toolbar-inset="true"
    :selected-ids="props.selectedIds ?? []"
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

  <NpcFolderDialog
    v-if="props.canManage"
    v-model:open="dialogOpen"
    :mode="mode"
    :folder="editingFolder"
    :parent-code="props.activeCode ?? ''"
    :parent-path="parentPath"
    :parent-options="parentOptions"
    :existing-codes="props.folders.map((folder) => folder.code)"
    :remove-blocked="removeBlocked"
    @save="onSave"
    @remove="onRemove"
  />
</template>
