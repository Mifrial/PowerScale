<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { TreeDropPlacement } from '@/modules/Core/UI/Enum/TreeDropPlacement';
import ConfirmDialog from '@/modules/Core/UI/Component/ConfirmDialog.vue';
import TreeEditor from '@/modules/Core/UI/Component/Tree/TreeEditor.vue';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import BestiarySectionDialog from '@/modules/Roleplay/Bestiary/Component/BestiarySectionDialog.vue';
import { bestiarySectionTreeService } from '@/modules/Roleplay/Bestiary/Service/Instance/bestiarySectionTreeService';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';

const props = defineProps<{
  packId: number;
  sections: BestiarySection[];
  canWrite: boolean;
  createOpen: boolean;
  active: boolean;
}>();
const emit = defineEmits<{
  saved: [sections: BestiarySection[]];
  'update:createOpen': [value: boolean];
}>();

const rows = ref<BestiarySection[]>([]);
const dirty = ref(false);
const error = ref<string | null>(null);

const dialogOpen = ref(false);
const dialogMode = ref<'create' | 'edit'>('create');
const editedCode = ref<string | null>(null);
const dialogParentCode = ref<string | null>(null);
const pendingRemoveCode = ref<string | null>(null);

watch(
  () => props.sections,
  (sections) => {
    rows.value = bestiarySectionTreeService.normalize(sections);
    dirty.value = false;
  },
  { immediate: true, deep: true },
);

watch(
  () => props.createOpen,
  (value) => {
    if (value) openCreate(null);
  },
);
watch(dialogOpen, (value) => {
  if (!value && props.createOpen) emit('update:createOpen', false);
});

const nodes = computed(() =>
  rows.value.map((section) => ({
    id: section.code,
    label: section.name || section.code,
    parentId: section.parentCode,
    sortOrder: section.sortOrder,
  })),
);
const editedSection = computed(() =>
  editedCode.value === null ? null : (rows.value.find((section) => section.code === editedCode.value) ?? null),
);
const parentOptions = computed(() => {
  const excluded = editedCode.value ? bestiarySectionTreeService.descendantCodes(rows.value, editedCode.value) : [];
  const items: { value: string | null; title: string }[] = [{ value: null, title: '— Корень —' }];
  for (const section of rows.value) {
    if (excluded.includes(section.code)) continue;
    items.push({ value: section.code, title: bestiarySectionTreeService.path(rows.value, section.code) });
  }

  return items;
});
const dialogParentPath = computed(() => {
  if (editedSection.value) return bestiarySectionTreeService.path(rows.value, editedSection.value.code);

  return dialogParentCode.value === null ? '' : bestiarySectionTreeService.path(rows.value, dialogParentCode.value);
});
const removeTargetName = computed(
  () => rows.value.find((section) => section.code === pendingRemoveCode.value)?.name ?? '',
);
const confirmOpen = computed({
  get: () => pendingRemoveCode.value !== null,
  set: (value: boolean) => {
    if (!value) pendingRemoveCode.value = null;
  },
});

function removeBlockReason(code: string): string | null {
  return bestiarySectionTreeService.hasChildren(rows.value, code) ? 'Сначала перенесите дочерние разделы.' : null;
}

function openCreate(parentCode: string | null): void {
  if (!props.canWrite) return;
  dialogMode.value = 'create';
  editedCode.value = null;
  dialogParentCode.value = parentCode;
  dialogOpen.value = true;
}

function openEdit(code: string): void {
  if (!props.canWrite) return;
  dialogMode.value = 'edit';
  editedCode.value = code;
  dialogParentCode.value = null;
  dialogOpen.value = true;
}

function onSave(payload: {
  code: string;
  name: string;
  description: string;
  icon: string;
  parentCode: string | null;
}): void {
  const next =
    dialogMode.value === 'create'
      ? bestiarySectionTreeService.add(rows.value, { id: 0, sortOrder: 0, ...payload })
      : editedCode.value !== null
        ? bestiarySectionTreeService.update(rows.value, editedCode.value, payload)
        : rows.value;
  rows.value = next;
  dirty.value = true;
  dialogOpen.value = false;
}

function requestRemove(code: string): void {
  if (!props.canWrite) return;
  pendingRemoveCode.value = code;
}

function confirmRemove(): void {
  const code = pendingRemoveCode.value;
  if (code !== null && !removeBlockReason(code)) {
    rows.value = bestiarySectionTreeService.remove(rows.value, code);
    dirty.value = true;
  }
  pendingRemoveCode.value = null;
}

function onRemove(): void {
  if (editedCode.value === null) return;
  requestRemove(editedCode.value);
  dialogOpen.value = false;
}

function onDrop(sourceCode: string, targetCode: string, placement: TreeDropPlacement): void {
  if (!props.canWrite) return;
  rows.value = bestiarySectionTreeService.drop(rows.value, sourceCode, targetCode, placement);
  dirty.value = true;
}

async function save(): Promise<void> {
  error.value = null;
  const errors = bestiarySectionTreeService.validate(rows.value);
  if (errors.length > 0) {
    error.value = errors.join('. ');

    return;
  }
  try {
    const result = await getBestiaryPackApi().savePackTree(props.packId, rows.value);
    rows.value = bestiarySectionTreeService.normalize(result.sections);
    dirty.value = false;
    emit('saved', result.sections);
  } catch (exception) {
    error.value = exception instanceof Error ? exception.message : 'Не удалось сохранить разделы';
  }
}
</script>

<template>
  <Teleport to="#editor-actions" defer>
    <v-btn
      v-if="active"
      color="primary"
      variant="tonal"
      size="small"
      prepend-icon="mdi-content-save"
      :disabled="!canWrite || !dirty"
      @click="save"
    >
      Сохранить дерево
    </v-btn>
  </Teleport>
  <v-card>
    <v-card-text>
      <div v-if="dirty" class="text-caption text-medium-emphasis mb-2">Есть несохранённые правки</div>
      <v-alert v-if="error" type="error" variant="tonal" class="mb-2">{{ error }}</v-alert>
      <TreeEditor
        :nodes="nodes"
        :readonly="!canWrite"
        empty-text="Разделов пока нет"
        edit-label="Редактировать раздел"
        add-child-label="Добавить подраздел"
        remove-label="Удалить раздел"
        :remove-block-reason="removeBlockReason"
        @edit="openEdit"
        @add-child="openCreate"
        @remove="requestRemove"
        @drop="onDrop"
      />
    </v-card-text>
    <ConfirmDialog
      v-model="confirmOpen"
      title="Удалить раздел"
      :text="`Раздел «${removeTargetName}» будет удалён. Существа в нём останутся без раздела.`"
      @confirm="confirmRemove"
    />
    <BestiarySectionDialog
      v-model="dialogOpen"
      :mode="dialogMode"
      :section="editedSection"
      :parent-code="dialogParentCode"
      :parent-path="dialogParentPath"
      :parent-options="parentOptions"
      :existing-codes="rows.map((section) => section.code)"
      :remove-blocked="editedSection ? removeBlockReason(editedSection.code) : null"
      @save="onSave"
      @remove="onRemove"
    />
  </v-card>
</template>
