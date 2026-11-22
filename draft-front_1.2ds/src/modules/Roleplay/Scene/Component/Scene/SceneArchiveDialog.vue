<script setup lang="ts">
const props = defineProps<{
  modelValue: boolean;
  name: string;
  loading: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  confirm: [];
}>();

function close(): void {
  emit('update:modelValue', false);
}

function confirm(): void {
  emit('confirm');
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="440" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="text-subtitle-1">Удалить локацию?</v-card-title>
      <v-card-text class="text-body-2">
        «{{ props.name }}» исчезнет из обычного списка. Строки и данные сохранятся.
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="close">Отмена</v-btn>
        <v-btn color="error" variant="flat" :loading="props.loading" @click="confirm">Удалить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
