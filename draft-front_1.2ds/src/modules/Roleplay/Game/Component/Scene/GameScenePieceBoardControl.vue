<script setup lang="ts">
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';

const props = defineProps<{
  piece: GamePiece | null;
  boards: readonly { id: number; name: string }[];
  disabled: boolean;
  saving: boolean;
}>();

const emit = defineEmits<{
  change: [boardId: number];
}>();

function onBoardChange(value: unknown): void {
  if (typeof value === 'number') emit('change', value);
}
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <div v-if="props.piece === null" class="text-caption text-medium-emphasis">
      Выберите фигуру на карте, чтобы сменить поле.
    </div>
    <template v-else>
      <div class="text-caption">{{ props.piece.label !== '' ? props.piece.label : `Фигура #${props.piece.id}` }}</div>
      <div v-if="!props.piece.isPlaced" class="text-caption text-medium-emphasis">Фигура ещё не размещена.</div>
      <v-select
        v-else
        :model-value="props.piece.boardId"
        :items="props.boards"
        item-title="name"
        item-value="id"
        label="Поле"
        density="compact"
        hide-details
        :disabled="props.disabled || props.saving"
        @update:model-value="onBoardChange"
      />
    </template>
  </div>
</template>
