<script setup lang="ts">
import { ref, watch } from 'vue';

const props = defineProps<{
  open: boolean;
  label: string;
  x: number;
  y: number;
}>();

defineEmits<{
  'update:open': [open: boolean];
  confirm: [comment: string];
  cancel: [];
}>();

const comment = ref('');

// Новый перенос — чистый комментарий: старый текст не должен приклеиться к другой фигуре.
watch(
  () => props.open,
  (open) => {
    if (open) comment.value = '';
  },
);
</script>

<template>
  <v-dialog :model-value="open" max-width="520" @update:model-value="$emit('update:open', $event)">
    <v-card>
      <v-card-title>Перенести вне правил?</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">
          «{{ props.label }}» встанет в точку {{ props.x }}:{{ props.y }} без проверки маршрута, ОД и препятствий.
          Открытый процесс фигуры будет закрыт, скорость сброшена.
        </p>
        <v-text-field v-model="comment" label="Комментарий ведущего" density="compact" hide-details />
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="$emit('cancel')">Отмена</v-btn>
        <v-spacer />
        <v-btn color="warning" variant="flat" @click="$emit('confirm', comment)">Перенести</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
