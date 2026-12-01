<script setup lang="ts">
import { ref, watch } from 'vue';
import type { MapLibrary } from '@/modules/Roleplay/Map/Dto/MapLibrary';
import type { MapVisibility } from '@/modules/Roleplay/Map/Enum/MapVisibility';
import { MAP_VISIBILITY_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_VISIBILITY_OPTIONS';

/** Настройки библиотеки карт: название, описание и видимость. */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
  library: MapLibrary | null;
  saving: boolean;
  error: string | null;
}>();
const emit = defineEmits<{
  save: [payload: { name: string; description: string; visibility: MapVisibility }];
}>();

const name = ref('');
const description = ref('');
const visibility = ref<MapVisibility>('public');

watch(
  () => [open.value, props.library] as const,
  () => {
    if (!open.value || !props.library) return;
    name.value = props.library.name;
    description.value = props.library.description;
    visibility.value = props.library.visibility;
  },
  { immediate: true },
);

/** Проверяет форму и отдаёт настройки. */
function submit(): void {
  if (name.value.trim() === '') return;
  emit('save', {
    name: name.value.trim(),
    description: description.value.trim(),
    visibility: visibility.value,
  });
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card>
      <v-card-title>Библиотека карт</v-card-title>
      <v-card-text>
        <v-text-field v-model="name" label="Название" autofocus class="mb-2" />
        <v-textarea v-model="description" label="Описание" rows="2" auto-grow class="mb-2" />
        <v-select
          v-model="visibility"
          :items="MAP_VISIBILITY_OPTIONS"
          item-title="title"
          item-value="value"
          label="Видимость библиотеки"
          hint="Приватная библиотека и все её папки скрыты от посетителей"
          variant="outlined"
          density="comfortable"
          persistent-hint
        />
        <v-alert v-if="props.error" type="error" variant="tonal" density="compact" class="mt-2">
          {{ props.error }}
        </v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" :loading="props.saving" :disabled="name.trim() === ''" @click="submit">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
