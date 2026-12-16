<script setup lang="ts">
import { SCENE_RENDER_SCALE_OPTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_RENDER_SCALE_OPTIONS';
import type { SceneRenderScale } from '@/modules/Roleplay/Scene/Enum/SceneRenderScale';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  sceneAnimation: boolean;
  waterAnimation: boolean;
  renderScale: SceneRenderScale;
  /** Ведущий на сцене с включённым туманом: можно смотреть глазами его НПС. */
  canToggleMasterFog?: boolean;
  masterFogSeeAll?: boolean;
}>();

const emit = defineEmits<{
  'update:sceneAnimation': [value: boolean];
  'update:waterAnimation': [value: boolean];
  'update:renderScale': [value: SceneRenderScale];
  'update:masterFogSeeAll': [value: boolean];
}>();

function onRenderScaleChange(value: SceneRenderScale | null): void {
  if (value === null) return;
  emit('update:renderScale', value);
}
</script>

<template>
  <v-dialog v-model="open" max-width="440">
    <v-card>
      <v-card-title class="text-body-1">Настройки сцены</v-card-title>
      <v-card-text class="d-flex flex-column ga-2">
        <p class="text-body-2 text-medium-emphasis mb-0">
          Личные настройки: сохраняются в браузере. Анимация действует и в игре, и в редакторе.
        </p>
        <v-switch
          :model-value="props.sceneAnimation"
          label="Анимация сцены"
          density="compact"
          hide-details
          color="primary"
          @update:model-value="emit('update:sceneAnimation', $event === true)"
        />
        <v-switch
          :model-value="props.waterAnimation"
          label="Анимация воды"
          density="compact"
          hide-details
          color="primary"
          :disabled="!props.sceneAnimation"
          @update:model-value="emit('update:waterAnimation', $event === true)"
        />
        <v-select
          :model-value="props.renderScale"
          :items="SCENE_RENDER_SCALE_OPTIONS"
          label="Разрешение карты"
          density="compact"
          hide-details
          @update:model-value="onRenderScaleChange"
        />
        <p class="text-caption text-medium-emphasis mb-0">
          Сниженное разрешение заметно облегчает игровую карту с водой и травой.
        </p>
        <template v-if="props.canToggleMasterFog">
          <v-divider class="my-2" />
          <div class="text-subtitle-2">Туман войны</div>
          <v-switch
            :model-value="props.masterFogSeeAll !== false"
            label="Видеть всё"
            density="compact"
            hide-details
            color="primary"
            @update:model-value="emit('update:masterFogSeeAll', $event === true)"
          />
          <p class="text-caption text-medium-emphasis mb-0">
            Выключено — сцена видна глазами выбранного НПС (по умолчанию первого НПС ведущего); выберите другую
            фигуру, чтобы сменить наблюдателя.
          </p>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
