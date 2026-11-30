<script setup lang="ts">
import { computed, ref } from 'vue';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import { GAME_PIECE_KIND_LABELS } from '@/modules/Roleplay/Game/Constant/Game/GAME_PIECE_KIND_LABELS';
import GameSceneParticipantPicker from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantPicker.vue';

const props = defineProps<{
  pieces: GamePiece[];
  characters: GameCharacterMembership[];
  gameId: number;
  /** Ведущий в фазе, где состав можно менять. */
  canManage: boolean;
  /** Можно ли начать постановку этой фигуры. */
  canPlace: (piece: GamePiece) => boolean;
  placingPieceId: number | null;
  saving: boolean;
  error: string | null;
}>();

const emit = defineEmits<{
  add: [entries: GameSceneRosterEntry[]];
  select: [piece: GamePiece];
  remove: [piece: GamePiece];
  place: [piece: GamePiece];
  cancelPlacement: [];
}>();

const pickerOpen = ref(false);

const participants = computed(() =>
  props.pieces
    .filter((piece) => piece.pieceKind === 'character' || piece.pieceKind === 'npc')
    .slice()
    .sort((left, right) => Number(left.isPlaced) - Number(right.isPlaced) || left.id - right.id),
);
const participantCharacterIds = computed(() =>
  participants.value
    .filter((piece) => piece.pieceKind === 'character')
    .map((piece) => piece.rosterId)
    .filter((id): id is number => typeof id === 'number'),
);
const participantNpcIds = computed(() =>
  participants.value
    .filter((piece) => piece.pieceKind === 'npc')
    .map((piece) => piece.rosterId ?? piece.actorId)
    .filter((id): id is number => typeof id === 'number'),
);

function nameOf(piece: GamePiece): string {
  if (piece.pieceKind === 'character') {
    const character = props.characters.find((item) => item.characterId === piece.rosterId);
    if (character !== undefined) return character.characterName;
  }

  return piece.label !== '' ? piece.label : `#${piece.id}`;
}

function statusOf(piece: GamePiece): string {
  return piece.isPlaced ? 'на карте' : 'не размещён';
}

function kindOf(piece: GamePiece): string {
  return GAME_PIECE_KIND_LABELS[piece.pieceKind];
}
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <div v-if="canManage" class="d-flex flex-wrap align-center ga-2">
      <v-btn variant="tonal" size="small" prepend-icon="mdi-account-plus-outline" @click="pickerOpen = true">
        Добавить участников
      </v-btn>
      <span class="text-caption text-medium-emphasis">Всего: {{ participants.length }}</span>
    </div>

    <v-alert v-if="placingPieceId !== null" type="info" variant="tonal" density="compact">
      Кликните по карте, чтобы поставить фигуру.
      <template #append>
        <v-btn size="small" variant="text" @click="emit('cancelPlacement')">Отмена</v-btn>
      </template>
    </v-alert>

    <v-list v-if="participants.length > 0" density="compact" class="py-0">
      <v-list-item v-for="piece in participants" :key="piece.id" :title="nameOf(piece)" @click="emit('select', piece)">
        <template #subtitle>
          {{ kindOf(piece) }} · {{ statusOf(piece) }}
          <span v-if="piece.isHidden"> · скрыт</span>
        </template>
        <template #append>
          <v-btn
            v-if="!piece.isPlaced"
            size="small"
            variant="text"
            prepend-icon="mdi-map-marker-plus-outline"
            :disabled="saving || !canPlace(piece)"
            @click.stop="emit('place', piece)"
          >
            Поставить
          </v-btn>
          <v-btn
            v-if="canManage"
            icon="mdi-account-minus-outline"
            size="small"
            variant="text"
            title="Убрать из сцены"
            :disabled="saving"
            @click.stop="emit('remove', piece)"
          />
        </template>
      </v-list-item>
    </v-list>
    <div v-else class="text-caption text-medium-emphasis">Участников пока нет.</div>

    <v-alert v-if="error" type="error" variant="tonal" density="compact">{{ error }}</v-alert>

    <GameSceneParticipantPicker
      v-model:open="pickerOpen"
      :game-id="gameId"
      :characters="characters"
      :participant-character-ids="participantCharacterIds"
      :participant-npc-ids="participantNpcIds"
      @select="(entries) => emit('add', entries)"
    />
  </div>
</template>
