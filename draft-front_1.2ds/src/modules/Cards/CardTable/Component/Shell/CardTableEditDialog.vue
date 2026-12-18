<script setup lang="ts">
import { ref, watch } from 'vue';

const props = defineProps<{ modelValue: boolean; name: string; disabled?: boolean }>();
const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  save: [name: string];
}>();

const draft = ref('');

watch(
  () => props.modelValue,
  (open) => {
    if (open) draft.value = props.name;
  },
);

function save(): void {
  if (props.disabled === true || draft.value.trim() === '') return;
  emit('save', draft.value);
}

watch(
  () => props.disabled,
  (disabled) => {
    if (disabled === true) emit('update:modelValue', false);
  },
);
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="420" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Переименовать стол</v-card-title>
      <v-card-text>
        <v-text-field
          v-model="draft"
          label="Название"
          maxlength="255"
          density="comfortable"
          :disabled="props.disabled === true"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="props.disabled === true" @click="emit('update:modelValue', false)">
          Отмена
        </v-btn>
        <v-btn color="primary" :disabled="props.disabled === true || draft.trim() === ''" @click="save">
          Сохранить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
