<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { BESTIARY_SECTION_ICONS } from '@/modules/Roleplay/Bestiary/Constant/BESTIARY_SECTION_ICONS';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import { slugify } from '@/modules/Roleplay/Rule/init';

const props = defineProps<{
  modelValue: boolean;
  mode: 'create' | 'edit';
  section: BestiarySection | null;
  parentCode: string | null;
  parentPath: string;
  parentOptions: { value: string | null; title: string }[];
  existingCodes: string[];
  removeBlocked: string | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  save: [payload: { code: string; name: string; description: string; icon: string; parentCode: string | null }];
  remove: [];
}>();

const isOpen = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});

const title = computed(() => (props.mode === 'create' ? 'Новый раздел' : 'Раздел'));
const resolvedCode = computed(() => (code.value.trim() || slugify(name.value)).trim());

const name = ref('');
const code = ref('');
const description = ref('');
const icon = ref('');
const selectedParent = ref<string | null>(null);
const error = ref<string | null>(null);

watch(
  () => [props.modelValue, props.section, props.mode, props.parentCode] as const,
  () => {
    if (!props.modelValue) return;
    error.value = null;
    if (props.mode === 'edit' && props.section) {
      name.value = props.section.name;
      code.value = props.section.code;
      description.value = props.section.description;
      icon.value = props.section.icon;
      selectedParent.value = props.section.parentCode;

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

function generateCode(): void {
  code.value = slugify(name.value);
}

function save(): void {
  if (name.value.trim() === '') {
    error.value = 'Укажите название раздела.';

    return;
  }
  if (!/^[a-z0-9][a-z0-9_-]{0,63}$/.test(resolvedCode.value)) {
    error.value = 'Код раздела: латиница, цифры, дефис или подчёркивание.';

    return;
  }
  if (props.mode === 'create' && props.existingCodes.includes(resolvedCode.value)) {
    error.value = 'Раздел с таким кодом уже есть.';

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
  <v-dialog v-model="isOpen" max-width="520">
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
              @click="generateCode"
            />
          </template>
        </v-text-field>
        <v-text-field
          v-model="code"
          label="Код"
          :disabled="props.mode === 'edit'"
          :placeholder="name.trim() ? slugify(name) : undefined"
          :hint="props.mode === 'edit' ? 'Код не меняется после создания' : 'Стабильный код раздела для ссылок'"
          persistent-hint
          class="mb-2"
        />
        <v-select
          v-model="selectedParent"
          :items="props.parentOptions"
          item-title="title"
          item-value="value"
          label="Родительский раздел"
          variant="outlined"
          density="comfortable"
          hide-details="auto"
          class="mb-2"
        />
        <v-textarea v-model="description" label="Описание" rows="2" auto-grow class="mb-2" />
        <v-select
          v-model="icon"
          :items="BESTIARY_SECTION_ICONS"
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
        <v-btn variant="text" @click="isOpen = false">Отмена</v-btn>
        <v-btn color="primary" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
