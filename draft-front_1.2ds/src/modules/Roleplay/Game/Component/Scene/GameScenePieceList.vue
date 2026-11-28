<script setup lang="ts">
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GAME_PIECE_KIND_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_KIND_LABELS';

defineProps<{
  pieces: GamePiece[];
  canEdit: boolean;
  saving: boolean;
}>();

const emit = defineEmits<{
  visibility: [piece: GamePiece];
  remove: [piece: GamePiece];
  place: [piece: GamePiece];
}>();

function where(piece: GamePiece): string {
  return piece.isPlaced ? `x=${piece.x}, y=${piece.y}` : 'не размещена';
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-title class="text-subtitle-2">Фигуры</v-card-title>
    <v-list v-if="pieces.length > 0" density="compact">
      <v-list-item v-for="piece in pieces" :key="piece.id" :title="piece.label || `#${piece.id}`">
        <template #subtitle>
          {{ GAME_PIECE_KIND_LABELS[piece.pieceKind] }} · {{ where(piece) }}
          <span v-if="piece.isHidden"> · скрыта</span>
        </template>
        <template #append>
          <v-btn
            v-if="!piece.isPlaced"
            size="small"
            variant="text"
            prepend-icon="mdi-map-marker-plus-outline"
            :disabled="!canEdit || saving || !piece.canMove"
            @click="emit('place', piece)"
          >
            Разместить
          </v-btn>
          <v-btn
            :icon="piece.isHidden ? 'mdi-eye-outline' : 'mdi-eye-off-outline'"
            size="small"
            variant="text"
            :title="piece.isHidden ? 'Показать' : 'Скрыть'"
            :disabled="!canEdit || saving || !piece.canMove"
            @click="emit('visibility', piece)"
          />
          <v-btn
            icon="mdi-delete-outline"
            size="small"
            variant="text"
            title="Убрать"
            :disabled="!canEdit || saving"
            @click="emit('remove', piece)"
          />
        </template>
      </v-list-item>
    </v-list>
    <v-card-text v-else class="text-caption text-medium-emphasis">Фигур пока нет</v-card-text>
  </v-card>
</template>
