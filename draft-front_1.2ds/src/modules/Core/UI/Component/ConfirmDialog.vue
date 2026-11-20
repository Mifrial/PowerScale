<script setup lang="ts">
withDefaults(
  defineProps<{
    title: string;
    text: string;
    confirmLabel?: string;
  }>(),
  {
    confirmLabel: 'Удалить',
  },
);

const open = defineModel<boolean>({ default: false });

const emit = defineEmits<{
  confirm: [];
}>();
</script>

<template>
  <v-dialog v-model="open" max-width="420">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">{{ title }}</v-card-title>
      <v-card-text class="text-body-2">{{ text }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="error" variant="tonal" @click="emit('confirm')">{{ confirmLabel }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
