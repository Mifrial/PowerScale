<script setup lang="ts">
import { ref, watch } from 'vue';
import type { SceneSummary } from '@/modules/Roleplay/Scene/Dto/SceneSummary';

const props = defineProps<{
  modelValue: boolean;
  locations: SceneSummary[];
  loading: boolean;
  error: string | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  create: [locationId: number, name: string];
}>();

const locationId = ref<number | null>(null);
const name = ref('');

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    locationId.value = props.locations[0]?.id ?? null;
    name.value = '';
  },
);

function create(): void {
  if (locationId.value === null) return;
  emit('create', locationId.value, name.value.trim());
}

function close(): void {
  emit('update:modelValue', false);
}
</script>

<template>
  <v-dialog :model-value="modelValue" max-width="520" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Сцена из локации</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">{{ error }}</v-alert>
        <v-select
          v-model="locationId"
          :items="locations"
          item-title="name"
          item-value="id"
          label="Локация"
          density="compact"
          :loading="loading"
          no-data-text="Нет доступных локаций"
        />
        <v-text-field v-model="name" label="Имя сцены" density="compact" maxlength="255" hint="Пусто — имя локации" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="close">Отмена</v-btn>
        <v-btn color="primary" :disabled="locationId === null" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
