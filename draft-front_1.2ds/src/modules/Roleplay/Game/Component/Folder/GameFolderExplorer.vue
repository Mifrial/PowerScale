<script setup lang="ts">
import FolderExplorer from '@/modules/Core/UI/Component/Folder/FolderExplorer.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import { GAME_FOLDER_ICONS } from '@/modules/Roleplay/Game/Constant/GAME_FOLDER_ICONS';

/** Проводник папок игры: общий Core-проводник с иконками игры. */
const props = defineProps<{
  folders: GameFolder[];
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
}>();

const emit = defineEmits<{
  'folder-change': [code: string | null];
  move: [fileId: string, folderCode: string];
  reorder: [sourceId: string, targetId: string, placement: 'before' | 'after'];
  openFile: [fileId: string];
  requestMoveFile: [fileId: string];
  'save-folders': [folders: GameFolder[]];
}>();

/** Пробрасывает перенос файла из Core-проводника. */
function onMove(fileId: string, folderCode: string): void {
  emit('move', fileId, folderCode);
}

/** Пробрасывает смену порядка файлов из Core-проводника. */
function onReorder(sourceId: string, targetId: string, placement: 'before' | 'after'): void {
  emit('reorder', sourceId, targetId, placement);
}
</script>

<template>
  <FolderExplorer
    :folders="props.folders"
    :files="props.files"
    :counts="props.counts"
    :active-code="props.activeCode"
    :can-manage="props.canManage"
    :labels="props.labels"
    :icons="GAME_FOLDER_ICONS"
    :toolbar-inset="props.toolbarInset"
    :can-reorder-files="props.canReorderFiles"
    :selected-ids="props.selectedIds"
    :visible-codes="props.visibleCodes"
    @folder-change="emit('folder-change', $event)"
    @move="onMove"
    @reorder="onReorder"
    @open-file="emit('openFile', $event)"
    @request-move-file="emit('requestMoveFile', $event)"
    @save-folders="emit('save-folders', $event)"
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
  </FolderExplorer>
</template>
