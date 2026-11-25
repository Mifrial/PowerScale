<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import type { BestiaryPackContentFilter } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackContentFilter';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { bestiaryPackFileTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiaryPackFileTreeService';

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

const dragEntry = ref<BestiaryPackCreature | null>(null);
const dropTarget = ref<string | null | undefined>(undefined);
let dragGhost: HTMLElement | null = null;

const currentSectionCode = computed({
  get: () => props.activeSectionCode,
  set: (value: string | null) => emit('update:activeSectionCode', value),
});
const path = computed(() => bestiaryPackFileTreeService.path(props.sections, props.activeSectionCode));
const content = computed(() =>
  bestiaryPackFileTreeService.filterContent(
    props.sections,
    props.creatures,
    props.activeVariationId,
    props.activeSectionCode,
    props.filter,
  ),
);
const folders = computed(() => content.value.sections);
const files = computed(() => content.value.entries);
const parentCode = computed(() => bestiaryPackFileTreeService.parentCode(props.sections, props.activeSectionCode));
const emptyText = computed(() => {
  if (folders.value.length > 0 || files.value.length > 0) return '';
  if (props.filter.name !== '' || props.filter.description !== null) return 'Ничего не найдено';

  return props.activeSectionCode === null ? 'В наборе пока нет папок и существ' : 'Папка пуста';
});
const folderRows = computed(() =>
  folders.value.map((section) => ({
    ...section,
    countLabel: folderCountLabel(section),
  })),
);

function creatureCountLabel(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  const word =
    mod10 === 1 && mod100 !== 11
      ? 'существо'
      : mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)
        ? 'существа'
        : 'существ';

  return `${count} ${word}`;
}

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

function enter(code: string): void {
  currentSectionCode.value = code;
}

function goUp(): void {
  currentSectionCode.value = parentCode.value;
}

function onDragStart(entry: BestiaryPackCreature, event: DragEvent): void {
  if (!props.canWrite) {
    event.preventDefault();

    return;
  }
  dragEntry.value = entry;
  if (!event.dataTransfer) return;

  event.dataTransfer.effectAllowed = 'move';
  event.dataTransfer.setData('text/plain', String(entry.creatureId));

  // Свой компактный drag-image: снимок строки/панели зависит от композиции браузера.
  dragGhost?.remove();
  const ghost = document.createElement('div');
  ghost.textContent = entry.creatureName || `Существо #${entry.creatureId}`;
  Object.assign(ghost.style, {
    position: 'fixed',
    top: '-1000px',
    left: '-1000px',
    padding: '8px 12px',
    borderRadius: '8px',
    background: '#fff',
    color: '#1a1a1a',
    boxShadow: '0 2px 8px rgba(0, 0, 0, 0.24)',
    fontSize: '14px',
    whiteSpace: 'nowrap',
  });
  const host = document.querySelector('.v-application') ?? document.body;
  host.appendChild(ghost);
  dragGhost = ghost;
  event.dataTransfer.setDragImage(ghost, 12, 16);
}

function onDragEnd(): void {
  dragEntry.value = null;
  dropTarget.value = undefined;
  dragGhost?.remove();
  dragGhost = null;
}

function onDragOver(sectionCode: string | null): void {
  const entry = dragEntry.value;
  if (!props.canWrite || entry === null || entry.sectionCode === sectionCode) return;
  dropTarget.value = sectionCode;
}

function onDragLeave(sectionCode: string | null): void {
  if (dropTarget.value === sectionCode) dropTarget.value = undefined;
}

function onDrop(sectionCode: string | null): void {
  const entry = dragEntry.value;
  onDragEnd();
  if (!props.canWrite || entry === null || entry.sectionCode === sectionCode) return;
  emit('dropCreature', entry, sectionCode);
}

onUnmounted(() => {
  dragGhost?.remove();
  dragGhost = null;
});
</script>

<template>
  <div class="bestiary-file-manager">
    <div class="d-flex align-center flex-wrap ga-1 mb-2">
      <v-btn
        size="small"
        variant="text"
        prepend-icon="mdi-arrow-up"
        :disabled="activeSectionCode === null"
        @click="goUp"
      >
        Вверх
      </v-btn>
      <v-btn
        size="small"
        variant="text"
        class="file-crumb"
        :class="{ 'file-drop-target': dropTarget === null }"
        @click="currentSectionCode = null"
        @dragover.prevent="onDragOver(null)"
        @dragleave="onDragLeave(null)"
        @drop.prevent="onDrop(null)"
      >
        Все существа
      </v-btn>
      <template v-for="(crumb, index) in path" :key="crumb.code">
        <v-icon size="small">mdi-chevron-right</v-icon>
        <v-btn
          size="small"
          variant="text"
          class="file-crumb"
          :class="{ 'file-drop-target': dropTarget === crumb.code }"
          :disabled="index === path.length - 1"
          @click="enter(crumb.code)"
          @dragover.prevent="onDragOver(crumb.code)"
          @dragleave="onDragLeave(crumb.code)"
          @drop.prevent="onDrop(crumb.code)"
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
        Новый раздел
      </v-btn>
    </div>

    <v-list density="compact" class="pa-0">
      <v-list-item
        v-for="section in folderRows"
        :key="section.code"
        class="file-row"
        :class="{ 'file-drop-target': dropTarget === section.code }"
        @click="enter(section.code)"
        @dragover.prevent="onDragOver(section.code)"
        @dragleave="onDragLeave(section.code)"
        @drop.prevent="onDrop(section.code)"
      >
        <template #prepend>
          <v-icon :icon="section.icon || 'mdi-folder'" />
        </template>
        <v-list-item-title>{{ section.name }}</v-list-item-title>
        <v-list-item-subtitle>{{ section.countLabel }}</v-list-item-subtitle>
        <template #append>
          <v-btn
            v-if="canWrite"
            icon="mdi-pencil-outline"
            size="small"
            variant="text"
            title="Редактировать раздел"
            @click.stop="emit('requestEditSection', section)"
          />
        </template>
      </v-list-item>

      <div
        v-for="entry in files"
        :key="`${entry.variationId}:${entry.creatureId}`"
        class="file-row-shell"
        :draggable="canWrite"
        @dragstart.stop="onDragStart(entry, $event)"
        @dragend.stop="onDragEnd"
      >
        <v-list-item class="file-row" @click="emit('openCreature', entry.creatureId)">
          <template #prepend>
            <v-icon class="file-row__handle">mdi-drag-vertical</v-icon>
            <v-icon>mdi-file-outline</v-icon>
          </template>
          <v-list-item-title>{{ entry.creatureName || `Существо #${entry.creatureId}` }}</v-list-item-title>
          <template #append>
            <v-btn
              icon="mdi-folder-move-outline"
              size="small"
              variant="text"
              title="Переместить в папку"
              :disabled="!canWrite"
              @click.stop="emit('requestMove', entry)"
            />
            <v-btn
              icon="mdi-delete"
              size="small"
              variant="text"
              title="Убрать из набора"
              :disabled="!canWrite"
              @click.stop="emit('removeCreature', entry)"
            />
          </template>
        </v-list-item>
      </div>
    </v-list>

    <div v-if="folders.length === 0 && files.length === 0" class="text-medium-emphasis text-body-2 pa-4">
      {{ emptyText }}
    </div>
  </div>
</template>

<style scoped>
.file-row-shell {
  border-radius: 8px;
}

.file-row-shell[draggable='true'] .file-row__handle {
  cursor: grab;
}

.file-row__handle {
  margin-right: 4px;
  opacity: 0.4;
}

.file-row {
  cursor: pointer;
  border-radius: 8px;
}

.file-crumb {
  text-transform: none;
}

.file-drop-target {
  background: rgba(var(--v-theme-primary), 0.1);
}
</style>
