<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import { GameNpcTagColorPaletteService } from '@/modules/Roleplay/Game/Service/GameNpcTagColorPaletteService';

const props = defineProps<{
  gameId: number;
  tags: GameNpcTag[];
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
  save: [payload: { gameId: number; colors: { code: string; color: string }[] }];
}>();

const palette = new GameNpcTagColorPaletteService();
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

    return { code: tag.code, label: tag.label, value, normalized: palette.normalizeColor(value) };
  }),
);
const hasInvalidColor = computed(() => rows.value.some((row) => row.normalized === null));

function setColor(code: string, value: string): void {
  draft.value = { ...draft.value, [code]: value };
}

function randomize(code: string): void {
  const used = rows.value.map((row) => row.normalized ?? row.value);

  setColor(code, palette.pickFreeColor(used));
}

function save(): void {
  if (hasInvalidColor.value || rows.value.length === 0) return;
  emit('save', {
    gameId: props.gameId,
    colors: rows.value.map((row) => ({ code: row.code, color: row.normalized ?? row.value })),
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
          <v-menu :close-on-content-click="false" location="bottom end">
            <template #activator="{ props: activatorProps }">
              <v-btn
                v-bind="activatorProps"
                :color="row.value"
                size="small"
                variant="tonal"
                :title="`Цвет тега ${row.label}`"
              >
                <v-icon icon="mdi-palette" />
              </v-btn>
            </template>
            <v-card width="280">
              <v-card-text class="d-flex flex-column ga-2">
                <v-color-picker
                  :model-value="row.value"
                  mode="hex"
                  hide-canvas
                  hide-inputs
                  hide-sliders
                  show-swatches
                  @update:model-value="setColor(row.code, String($event))"
                />
                <v-text-field
                  :model-value="row.value"
                  label="#RRGGBB"
                  density="compact"
                  hide-details="auto"
                  :error="row.normalized === null"
                  @update:model-value="setColor(row.code, String($event))"
                />
                <v-btn variant="tonal" size="small" prepend-icon="mdi-shuffle" @click="randomize(row.code)">
                  Случайный
                </v-btn>
              </v-card-text>
            </v-card>
          </v-menu>
        </div>
        <div v-if="tags.length === 0" class="text-medium-emphasis text-body-2">У игры пока нет тегов.</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :disabled="hasInvalidColor || tags.length === 0" @click="save">
          Сохранить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
