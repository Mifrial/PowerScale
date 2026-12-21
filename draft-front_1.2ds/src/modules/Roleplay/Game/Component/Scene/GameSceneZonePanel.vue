<script setup lang="ts">
import { computed } from 'vue';
import ColorField from '@/modules/Core/UI/Component/Input/ColorField.vue';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import { GAME_DEPLOY_ZONE_COLOR } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_TOOLS';

const props = defineProps<{
  zones: SceneDraftElement[];
  selectedId: number | null;
  canEdit: boolean;
}>();

const emit = defineEmits<{
  select: [id: number];
  draw: [];
  remove: [id: number];
  update: [id: number, patch: SceneElementProps];
}>();

const selected = computed(() => props.zones.find((zone) => zone.id === props.selectedId) ?? null);

function patch(id: number, key: 'label' | 'color', value: string | null): void {
  emit('update', id, { [key]: value ?? '' });
}
</script>

<template>
  <div class="d-flex flex-column ga-2">
    <div v-if="canEdit" class="d-flex flex-wrap ga-2">
      <v-btn variant="tonal" size="small" prepend-icon="mdi-selection" @click="emit('draw')"> Нарисовать зону </v-btn>
      <span class="text-caption text-medium-emphasis align-self-center">Зон: {{ zones.length }}</span>
    </div>

    <v-list v-if="zones.length > 0" density="compact" class="py-0">
      <v-list-item
        v-for="zone in zones"
        :key="zone.id"
        :active="zone.id === selectedId"
        :title="zone.props.label || 'Зона расстановки'"
        :subtitle="zone.shape.type === 'polygon' ? 'Полигон' : 'Прямоугольник'"
        @click="emit('select', zone.id)"
      >
        <template #prepend>
          <span class="zone-color" :style="{ background: zone.props.color ?? GAME_DEPLOY_ZONE_COLOR }" />
        </template>
        <template #append>
          <v-btn
            v-if="canEdit"
            icon="mdi-delete-outline"
            size="small"
            variant="text"
            title="Удалить зону"
            @click.stop="emit('remove', zone.id)"
          />
        </template>
      </v-list-item>
    </v-list>
    <div v-else class="text-caption text-medium-emphasis">
      Зон пока нет. Игроки не смогут расставить персонажей, пока зона не нарисована.
    </div>

    <template v-if="canEdit && selected !== null">
      <v-text-field
        :model-value="selected.props.label ?? ''"
        label="Подпись зоны"
        density="compact"
        variant="outlined"
        hide-details
        @update:model-value="(value) => patch(selected!.id, 'label', value)"
      />
      <ColorField
        :model-value="selected.props.color ?? GAME_DEPLOY_ZONE_COLOR"
        label="Цвет зоны"
        :random="false"
        @update:model-value="(value) => patch(selected!.id, 'color', value)"
      />
    </template>
  </div>
</template>

<style scoped>
.zone-color {
  display: inline-block;
  width: 14px;
  height: 14px;
  margin-inline-end: 12px;
  border-radius: 4px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.35);
}
</style>
