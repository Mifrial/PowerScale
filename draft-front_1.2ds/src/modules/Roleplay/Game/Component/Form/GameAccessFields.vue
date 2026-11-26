<script setup lang="ts">
import { GAME_JOIN_POLICY_OPTIONS } from '@/modules/Roleplay/Game/Constant/GameJoinPolicy/GAME_JOIN_POLICY_OPTIONS';
import { GAME_VISIBILITY_OPTIONS } from '@/modules/Roleplay/Game/Constant/GameVisibility/GAME_VISIBILITY_OPTIONS';
import type { GameJoinPolicy } from '@/modules/Roleplay/Game/Enum/GameJoinPolicy';
import type { GameVisibility } from '@/modules/Roleplay/Game/Enum/GameVisibility';

const visibility = defineModel<GameVisibility>('visibility', { required: true });
const joinPolicy = defineModel<GameJoinPolicy>('joinPolicy', { required: true });
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <v-select
      v-model="visibility"
      label="Видимость"
      :items="GAME_VISIBILITY_OPTIONS"
      item-title="label"
      item-value="value"
      hide-details="auto"
    />
    <v-select
      v-model="joinPolicy"
      label="Вступление"
      :items="GAME_JOIN_POLICY_OPTIONS"
      item-title="label"
      item-value="value"
      hide-details="auto"
    />
  </div>
</template>
