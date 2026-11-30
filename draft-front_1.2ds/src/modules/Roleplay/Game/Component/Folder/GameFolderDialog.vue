<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { GAME_FOLDER_ICONS } from '@/modules/Roleplay/Game/Constant/GAME_FOLDER_ICONS';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import { slugify } from '@/modules/Roleplay/Rule/init';

/** Диалог создания/редактирования папки игры: одинаковая форма для НПС и сцен. */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
  mode: 'create' | 'edit';
  folder: GameFolder | null;
  parentCode: string;
  parentPath: string;
  parentOptions: { value: string; title: string }[];
  existingCodes: string[];
  removeBlocked: string | null;
}>();
const emit = defineEmits<{
  save: [payload: { code: string; name: string; description: string; icon: string; parentCode: string }];
  remove: [];
}>();

const name = ref('');
const code = ref('');
const description = ref('');
const icon = ref('');
const selectedParent = ref('');
const error = ref<string | null>(null);

const title = computed(() => (props.mode === 'create' ? 'Новая папка' : 'Папка'));
const resolvedCode = computed(() => (code.value.trim() || slugify(name.value)).trim());

watch(
  () => [open.value, props.folder, props.mode, props.parentCode] as const,
  () => {
    if (!open.value) return;
    error.value = null;
    if (props.mode === 'edit' && props.folder) {
      name.value = props.folder.name;
      code.value = props.folder.code;
      description.value = props.folder.description;
      icon.value = props.folder.icon;
      selectedParent.value = props.folder.parentCode;

      return;
    }
    name.value = '';
    code.value = '';
    description.value = '';
    icon.value = '';
    selectedParent.value = props.parentCode;
  },
  { immediate: true },
);

function save(): void {
  if (name.value.trim() === '') {
    error.value = 'Укажите название папки.';

    return;
  }
  if (!/^[a-z0-9][a-z0-9_-]{0,63}$/.test(resolvedCode.value)) {
    error.value = 'Код папки: латиница, цифры, дефис или подчёркивание.';

    return;
  }
  if (props.mode === 'create' && props.existingCodes.includes(resolvedCode.value)) {
    error.value = 'Папка с таким кодом уже есть.';

    return;
  }
  error.value = null;
  emit('save', {
    code: resolvedCode.value,
    name: name.value.trim(),
    description: description.value.trim(),
    icon: icon.value.trim(),
    parentCode: selectedParent.value,
  });
}
</script>

<template>
  <v-dialog v-model="open" max-width="520">
    <v-card>
      <v-card-title>{{ title }}</v-card-title>
      <v-card-text>
        <div v-if="props.parentPath" class="text-caption text-medium-emphasis mb-3">Путь: {{ props.parentPath }}</div>
        <v-text-field v-model="name" label="Название" autofocus class="mb-2">
          <template #append-inner>
            <v-btn
              v-if="props.mode === 'create'"
              icon="mdi-auto-fix"
              size="small"
              variant="text"
              density="compact"
              title="Сгенерировать код из названия"
              :disabled="!name.trim()"
              @click="code = slugify(name)"
            />
          </template>
        </v-text-field>
        <v-text-field
          v-model="code"
          label="Код"
          :disabled="props.mode === 'edit'"
          :placeholder="name.trim() ? slugify(name) : undefined"
          :hint="props.mode === 'edit' ? 'Код не меняется после создания' : 'Стабильный код папки для ссылок'"
          persistent-hint
          class="mb-2"
        />
        <v-select
          v-model="selectedParent"
          :items="props.parentOptions"
          item-title="title"
          item-value="value"
          label="Родительская папка"
          variant="outlined"
          density="comfortable"
          hide-details="auto"
          class="mb-2"
        />
        <v-textarea v-model="description" label="Описание" rows="2" auto-grow class="mb-2" />
        <v-select
          v-model="icon"
          :items="GAME_FOLDER_ICONS"
          item-title="title"
          item-value="value"
          label="Иконка"
          variant="outlined"
          density="comfortable"
          hide-details="auto"
        >
          <template #selection="{ item }">
            <span class="d-flex align-center ga-2">
              <v-icon v-if="item.raw.value" :icon="item.raw.value" size="18" />
              <span>{{ item.raw.title }}</span>
            </span>
          </template>
          <template #item="{ props: itemProps, item }">
            <v-list-item v-bind="itemProps">
              <template #prepend>
                <v-icon v-if="item.raw.value" :icon="item.raw.value" size="18" />
              </template>
            </v-list-item>
          </template>
        </v-select>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-2">{{ error }}</v-alert>
        <v-alert v-if="props.removeBlocked" type="info" variant="tonal" density="compact" class="mt-2">
          {{ props.removeBlocked }}
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-btn
          v-if="props.mode === 'edit'"
          color="error"
          variant="text"
          :disabled="!!props.removeBlocked"
          @click="emit('remove')"
        >
          Удалить
        </v-btn>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
