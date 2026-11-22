<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ColorField from '@/modules/Core/UI/Component/Input/ColorField.vue';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';

const props = defineProps<{
  gameId: number;
  tags: GameNpcTag[];
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
  save: [payload: { gameId: number; colors: { code: string; color: string }[] }];
}>();

const draft = ref<Record<string, string>>({});

watch(
  () => props.tags,
  (tags) => {
    draft.value = Object.fromEntries(tags.map((tag) => [tag.code, tag.color]));
  },
  { immediate: true },
);

const rows = computed(() =>
  props.tags.map((tag) => {
    const value = draft.value[tag.code] ?? tag.color;

    return { code: tag.code, label: tag.label, value };
  }),
);

function usedColorsOf(code: string): string[] {
  return rows.value.filter((row) => row.code !== code).map((row) => row.value);
}

function setColor(code: string, value: string): void {
  draft.value = { ...draft.value, [code]: value };
}

function save(): void {
  if (rows.value.length === 0) return;
  emit('save', {
    gameId: props.gameId,
    colors: rows.value.map((row) => ({ code: row.code, color: row.value })),
  });
}
</script>

<template>
  <v-dialog v-model="open" max-width="620">
    <v-card>
      <v-card-title class="text-subtitle-1">Цвета тегов</v-card-title>
      <v-card-text>
        <p class="text-body-2 text-medium-emphasis mb-3">
          Цвет меняется у всех NPC игры. Добавлять и удалять теги можно в карточке NPC.
        </p>
        <div v-for="row in rows" :key="row.code" class="d-flex align-center ga-2 mb-2">
          <v-chip :color="row.value" size="small" variant="tonal">{{ row.code }}</v-chip>
          <span class="text-body-2">{{ row.label }}</span>
          <v-spacer />
          <ColorField
            :model-value="row.value"
            :used-colors="usedColorsOf(row.code)"
            @update:model-value="setColor(row.code, $event)"
          />
        </div>
        <div v-if="tags.length === 0" class="text-medium-emphasis text-body-2">У игры пока нет тегов.</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :disabled="tags.length === 0" @click="save">Сохранить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
