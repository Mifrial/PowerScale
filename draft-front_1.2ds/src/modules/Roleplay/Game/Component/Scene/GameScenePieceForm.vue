<script setup lang="ts">
import { computed, ref } from 'vue';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import { GAME_PIECE_KIND_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_KIND_LABELS';

const props = defineProps<{
  canEdit: boolean;
  saving: boolean;
}>();

const emit = defineEmits<{
  add: [data: Omit<AddGameScenePieceData, 'sceneId' | 'expectedStateVersion'>];
}>();

/** Персонажи и НПС добавляются панелью участников, здесь только предметы сцены. */
const pieceKind = ref<'object' | 'decor'>('object');
const label = ref('');
const kindOptions = computed(() =>
  (['object', 'decor'] as const).map((value) => ({ value, title: GAME_PIECE_KIND_LABELS[value] })),
);
const canAdd = computed(() => props.canEdit && !props.saving);

function add(): void {
  if (!canAdd.value) return;
  emit('add', { pieceKind: pieceKind.value, label: label.value.trim() });
  label.value = '';
}
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <v-select v-model="pieceKind" :items="kindOptions" density="compact" label="Вид" hide-details />
    <v-text-field v-model="label" density="compact" label="Подпись" maxlength="255" hide-details />
    <v-btn
      size="small"
      color="primary"
      variant="tonal"
      class="align-self-start"
      :disabled="!canAdd"
      :loading="saving"
      @click="add"
    >
      Добавить
    </v-btn>
  </div>
</template>
