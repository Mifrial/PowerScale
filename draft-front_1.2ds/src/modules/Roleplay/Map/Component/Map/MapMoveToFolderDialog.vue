<script setup lang="ts">
import { ref, watch } from 'vue';
import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import { folderTreeService } from '@/modules/Core/UI/Service/Instance/folderTreeService';

/** Диалог переноса карты в папку библиотеки. */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
  mapName: string;
  currentCode: string;
  folders: MapFolder[];
}>();
const emit = defineEmits<{
  move: [code: string];
}>();

const selectedCode = ref('');

watch(
  () => [open.value, props.currentCode] as const,
  () => {
    if (open.value) selectedCode.value = props.currentCode;
  },
  { immediate: true },
);
</script>

<template>
  <v-dialog v-model="open" max-width="480">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">Переместить «{{ props.mapName }}»</v-card-title>
      <v-card-text>
        <v-select
          v-model="selectedCode"
          :items="folderTreeService.selectOptions(props.folders)"
          item-title="label"
          item-value="value"
          label="Папка"
          variant="outlined"
          density="comfortable"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" @click="emit('move', selectedCode)">Переместить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
