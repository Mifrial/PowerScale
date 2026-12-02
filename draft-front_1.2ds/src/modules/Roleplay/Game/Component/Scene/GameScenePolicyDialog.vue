<script setup lang="ts">
import type { GameScenePolicyConflict } from '@/modules/Roleplay/Game/Dto/Scene/GameScenePolicyConflict';
import { GAME_SCENE_POLICY_CONFLICT_LABELS } from '@/modules/Roleplay/Game/Constant/Scene/GAME_SCENE_POLICY_CONFLICT_LABELS';

defineProps<{
  open: boolean;
  conflicts: GameScenePolicyConflict[];
}>();

defineEmits<{
  'update:open': [open: boolean];
}>();
</script>

<template>
  <v-dialog :model-value="open" max-width="560" scrollable @update:model-value="$emit('update:open', $event)">
    <v-card>
      <v-card-title>Проверяемую сцену включить нельзя</v-card-title>
      <v-card-text>
        <p class="text-body-2 mb-3">Поправьте расстановку и попробуйте снова:</p>
        <v-list density="compact">
          <v-list-item v-for="conflict in conflicts" :key="conflict.pieceId">
            <v-list-item-title>{{ conflict.label }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ GAME_SCENE_POLICY_CONFLICT_LABELS[conflict.code] }} · {{ conflict.x }}:{{ conflict.y }}
            </v-list-item-subtitle>
          </v-list-item>
        </v-list>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" variant="text" @click="$emit('update:open', false)">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
