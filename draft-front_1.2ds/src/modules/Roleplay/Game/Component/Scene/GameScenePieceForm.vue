<script setup lang="ts">
import { computed, ref } from 'vue';
import type { AddGameScenePieceData } from '@/modules/Roleplay/Game/Dto/Scene/AddGameScenePieceData';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import { GAME_PIECE_KIND_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_KIND_LABELS';

const props = defineProps<{
  npcs: GameNpcListItem[];
  canEdit: boolean;
  saving: boolean;
}>();

const emit = defineEmits<{
  add: [data: Omit<AddGameScenePieceData, 'sceneId' | 'expectedStateVersion'>];
}>();

const pieceKind = ref<'object' | 'decor' | 'npc'>('object');
const label = ref('');
const npcId = ref<number | null>(null);
const kindOptions = computed(() =>
  (['object', 'decor', 'npc'] as const).map((value) => ({ value, title: GAME_PIECE_KIND_LABELS[value] })),
);
const canAdd = computed(() => props.canEdit && !props.saving && (pieceKind.value !== 'npc' || npcId.value !== null));

function add(): void {
  if (!canAdd.value) return;
  emit('add', {
    pieceKind: pieceKind.value,
    ...(pieceKind.value === 'npc' ? { npcId: npcId.value ?? undefined } : {}),
    label: label.value.trim(),
  });
  label.value = '';
}
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <v-select v-model="pieceKind" :items="kindOptions" density="compact" label="Вид" hide-details />
    <v-select
      v-if="pieceKind === 'npc'"
      v-model="npcId"
      :items="npcs"
      item-title="name"
      item-value="id"
      density="compact"
      label="НПС"
      hide-details
    />
    <v-text-field v-else v-model="label" density="compact" label="Подпись" maxlength="255" hide-details />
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
