<script setup lang="ts">
import { ref, watch } from 'vue';

const props = defineProps<{ modelValue: boolean; name: string }>();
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
  if (draft.value.trim() === '') return;
  emit('save', draft.value);
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="420" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Переименовать стол</v-card-title>
      <v-card-text>
        <v-text-field v-model="draft" label="Название" maxlength="255" density="comfortable" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="draft.trim() === ''" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
