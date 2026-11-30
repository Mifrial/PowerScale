<script setup lang="ts">
import { computed } from 'vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import GameFolderExplorer from '@/modules/Roleplay/Game/Component/Folder/GameFolderExplorer.vue';

/** Проводник папок НПС: общий проводник игры с доменными подписями и id НПС. */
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

function npcIdOf(fileId: string): number | null {
  const npcId = Number(fileId);
  if (fileId.startsWith('batch:') || !Number.isInteger(npcId) || npcId <= 0) return null;

  return npcId;
}

function onMove(fileId: string, folderCode: string): void {
  const npcId = npcIdOf(fileId);
  if (npcId !== null) emit('move', npcId, folderCode);
}

function onReorder(sourceId: string, targetId: string, placement: 'before' | 'after'): void {
  const source = npcIdOf(sourceId);
  const target = npcIdOf(targetId);
  if (source !== null && target !== null) emit('reorder', source, target, placement);
}

function onRequestMove(fileId: string): void {
  if (npcIdOf(fileId) !== null) emit('requestMoveFile', fileId);
}
</script>

<template>
  <GameFolderExplorer
    :folders="props.folders"
    :files="props.files"
    :counts="props.counts"
    :active-code="props.activeCode"
    :can-manage="props.canManage"
    :labels="labels"
    :selected-ids="props.selectedIds"
    :visible-codes="props.visibleCodes"
    @folder-change="emit('folder-change', $event)"
    @move="onMove"
    @reorder="onReorder"
    @open-file="emit('openFile', $event)"
    @request-move-file="onRequestMove"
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
  </GameFolderExplorer>
</template>
