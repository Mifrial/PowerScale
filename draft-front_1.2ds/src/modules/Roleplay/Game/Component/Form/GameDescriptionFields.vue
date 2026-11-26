<script setup lang="ts">
import { GAME_STATUS_OPTIONS } from '@/modules/Roleplay/Game/Constant/GameStatus/GAME_STATUS_OPTIONS';
import { gamePhpMode } from '@/modules/Roleplay/Game/Service/Instance/gamePhpMode';
import type { GameStatus } from '@/modules/Roleplay/Game/Enum/GameStatus';

const name = defineModel<string>('name', { required: true });
const shortDescription = defineModel<string>('shortDescription', { required: true });
const description = defineModel<string>('description', { required: true });
const status = defineModel<GameStatus>('status', { required: true });
const tags = defineModel<string[]>('tags', { required: true });
const forbiddenTags = defineModel<string[]>('forbiddenTags', { required: true });
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <v-text-field v-model="name" label="Название" hide-details="auto" />
    <v-text-field v-model="shortDescription" label="Краткое описание (для карточки в списке)" hide-details="auto" />
    <v-textarea v-model="description" label="Полное описание" rows="3" hide-details="auto" />
    <v-select
      v-model="status"
      label="Статус"
      :items="GAME_STATUS_OPTIONS"
      item-title="label"
      item-value="value"
      hide-details="auto"
    />
    <!-- GAP post-release: теги игры PHP не хранит; не путать с признаками правил. -->
    <template v-if="!gamePhpMode.isEnabled()">
      <v-combobox v-model="tags" label="Теги игры (жанр, сеттинг)" multiple chips />
      <v-combobox v-model="forbiddenTags" label="Запретные теги (ограничения)" multiple chips />
    </template>
  </div>
</template>
