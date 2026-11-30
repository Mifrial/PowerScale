<script setup lang="ts">
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneRosterEntry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneRosterEntry';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import GameSceneParticipantsPanel from '@/modules/Roleplay/Game/Component/Scene/GameSceneParticipantsPanel.vue';

const props = defineProps<{
  open: boolean;
  pieces: GamePiece[];
  characters: GameCharacterMembership[];
  gameId: number;
  warnings: string[];
  loading: boolean;
  error: string | null;
  canManage: boolean;
  /** Подпись подтверждения: запуск из управления или обычный переход фазы. */
  confirmLabel?: string;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  addParticipants: [entries: GameSceneRosterEntry[]];
  removeParticipant: [piece: GamePiece];
  confirm: [];
}>();

function cannotPlace(): boolean {
  return false;
}

function onOpenChange(value: boolean): void {
  emit('update:open', value);
}
</script>

<template>
  <v-dialog :model-value="props.open" max-width="520" @update:model-value="onOpenChange">
    <v-card>
      <v-card-title>Начать расстановку?</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
        <v-alert v-if="props.warnings.length > 0" type="warning" variant="tonal" density="compact">
          <div class="font-weight-medium mb-1">Проверьте сцену перед расстановкой:</div>
          <ul class="text-body-2">
            <li v-for="warning in props.warnings" :key="warning">{{ warning }}</li>
          </ul>
        </v-alert>

        <GameSceneParticipantsPanel
          :pieces="props.pieces"
          :characters="props.characters"
          :game-id="props.gameId"
          :can-manage="props.canManage"
          :can-place="cannotPlace"
          :placing-piece-id="null"
          :saving="props.loading"
          :error="props.error"
          @add="(entries) => emit('addParticipants', entries)"
          @remove="(piece) => emit('removeParticipant', piece)"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:open', false)">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :loading="props.loading" @click="emit('confirm')">
          {{ props.confirmLabel ?? 'Продолжить' }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
