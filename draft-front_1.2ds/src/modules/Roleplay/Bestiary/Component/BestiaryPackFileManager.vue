<script setup lang="ts">
import { computed } from 'vue';
import FileExplorer from '@/modules/Core/UI/Component/FileExplorer/FileExplorer.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerFolder } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFolder';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { bestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryPackFileTreeService';
import { creatureCountLabel } from '@/modules/Roleplay/Bestiary/Utils/creatureCountLabel';

const props = defineProps<{
  sections: BestiarySection[];
  creatures: BestiaryPackCreature[];
  activeVariationId: number | null;
  activeSectionCode: string | null;
  canWrite: boolean;
  filter: BestiaryPackContentFilter;
}>();

const emit = defineEmits<{
  'update:activeSectionCode': [value: string | null];
  openCreature: [creatureId: number];
  removeCreature: [entry: BestiaryPackCreature];
  requestMove: [entry: BestiaryPackCreature];
  dropCreature: [entry: BestiaryPackCreature, sectionCode: string | null];
  requestCreateFolder: [];
  requestEditSection: [section: BestiarySection];
}>();

const content = computed(() =>
  bestiaryPackFileTreeService.filterContent(
    props.sections,
    props.creatures,
    props.activeVariationId,
    props.activeSectionCode,
    props.filter,
  ),
);
const entriesById = computed(
  () => new Map(props.creatures.map((entry) => [`${entry.variationId}:${entry.creatureId}`, entry])),
);
const sectionsByCode = computed(() => new Map(props.sections.map((section) => [section.code, section])));
const folders = computed<ExplorerFolder[]>(() =>
  content.value.sections.map((section) => ({
    code: section.code,
    name: section.name,
    parentCode: section.parentCode ?? null,
    icon: section.icon,
    sortOrder: section.sortOrder,
    countLabel: folderCountLabel(section),
  })),
);
const files = computed<ExplorerFile[]>(() =>
  content.value.entries.map((entry) => ({
    id: `${entry.variationId}:${entry.creatureId}`,
    name: entry.creatureName || `Существо #${entry.creatureId}`,
    folderCode: entry.sectionCode,
    sortOrder: entry.sortOrder,
  })),
);
const labels = computed<ExplorerLabels>(() => ({
  allLabel: 'Все существа',
  rootLabel: null,
  createLabel: 'Новый раздел',
  editLabel: 'Редактировать раздел',
  moveLabel: 'Переместить в папку',
  deleteLabel: 'Убрать из набора',
  emptyText:
    props.filter.name !== '' || props.filter.description !== null
      ? 'Ничего не найдено'
      : props.activeSectionCode === null
        ? 'В наборе пока нет папок и существ'
        : 'Папка пуста',
  searchEmptyText: 'Ничего не найдено',
}));

function folderCountLabel(section: BestiarySection): string {
  const count = bestiaryPackFileTreeService.matchingCount(
    props.sections,
    props.creatures,
    props.activeVariationId,
    section.code,
    props.filter,
  );
  if (props.filter.name === '') return creatureCountLabel(count);
  if (count > 0) return `Найдено: ${creatureCountLabel(count)}`;

  return bestiaryPackFileTreeService.sectionNameMatches(section, props.filter)
    ? 'Совпадение по названию'
    : 'Совпадение по описанию';
}

function entryOf(file: ExplorerFile): BestiaryPackCreature | null {
  return entriesById.value.get(file.id) ?? null;
}

function onOpen(file: ExplorerFile): void {
  const entry = entryOf(file);
  if (entry) emit('openCreature', entry.creatureId);
}

function onRequestMove(file: ExplorerFile): void {
  const entry = entryOf(file);
  if (entry) emit('requestMove', entry);
}

function onRemove(file: ExplorerFile): void {
  const entry = entryOf(file);
  if (entry) emit('removeCreature', entry);
}

function onEdit(folder: ExplorerFolder): void {
  const section = sectionsByCode.value.get(folder.code);
  if (section) emit('requestEditSection', section);
}

function onDropIntoFolder(fileId: string, sectionCode: string | null): void {
  const entry = entriesById.value.get(fileId);
  if (entry) emit('dropCreature', entry, sectionCode);
}
</script>

<template>
  <FileExplorer
    :folders="folders"
    :files="files"
    :active-code="props.activeSectionCode"
    :labels="labels"
    :can-write="props.canWrite"
    @update:active-code="emit('update:activeSectionCode', $event)"
    @open-file="onOpen"
    @request-move-file="onRequestMove"
    @remove-file="onRemove"
    @request-create-folder="emit('requestCreateFolder')"
    @request-edit-folder="onEdit"
    @drop-file-into-folder="onDropIntoFolder"
  />
</template>
