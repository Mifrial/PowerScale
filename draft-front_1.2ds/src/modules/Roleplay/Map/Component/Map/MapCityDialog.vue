<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { MapCityDefaults } from '@/modules/Roleplay/Map/Dto/MapCityDefaults';
import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';
import { MAP_NODE_ICON_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_NODE_ICON_OPTIONS';
import { MAP_PLACE_SYMBOL, placeKindOfIcon } from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  name: string;
  icon: string;
  defaults: MapCityDefaults;
  submitting: boolean;
}>();

const emit = defineEmits<{
  submit: [options: MapCityOptions];
}>();

const placeName = ref('');
const placeIcon = ref('');
const radius = ref(48);
const irregularity = ref(12);
const seed = ref(0);

/** Подсказка: какой знак получится на карте. */
const kindTitle = computed(() => {
  const kind = placeKindOfIcon(placeIcon.value);
  const titles: Record<string, string> = {
    city: 'город',
    town: 'городок',
    village: 'село',
    castle: 'крепость',
    fort: 'форт',
  };

  return `${titles[kind]}, знак ${MAP_PLACE_SYMBOL[kind].width} px`;
});

function reset(): void {
  placeName.value = props.name;
  placeIcon.value = props.icon || 'mdi-city';
  radius.value = props.defaults.radius;
  irregularity.value = props.defaults.irregularity;
  seed.value = 0;
}

watch(open, (value) => {
  if (value) reset();
});

function submit(): void {
  emit('submit', {
    name: placeName.value.trim() || 'Город',
    icon: (placeIcon.value ?? '').trim() || 'mdi-city',
    radius: clamp(radius.value, 12, 140),
    irregularity: clamp(irregularity.value, 0, 40),
    seed: Math.max(0, Math.round(seed.value || 0)),
  });
}

function clamp(value: number, min: number, max: number): number {
  if (!Number.isFinite(value)) return min;

  return Math.min(max, Math.max(min, Math.round(value)));
}
</script>

<template>
  <v-dialog v-model="open" max-width="520" :persistent="props.submitting">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">Город на карте</v-card-title>
      <v-card-text>
        <p class="text-caption text-medium-emphasis mb-3">
          На карте региона город — условный знак, а не план застройки: пятно задаёт место и проходимость, знак рисуется
          по типу места. План города живёт на отдельной карте, на неё ведёт ссылка узла.
        </p>
        <v-row dense>
          <v-col cols="12" sm="7">
            <v-text-field v-model="placeName" label="Название" variant="outlined" density="comfortable" autofocus />
          </v-col>
          <v-col cols="12" sm="5">
            <v-combobox
              v-model="placeIcon"
              :items="MAP_NODE_ICON_OPTIONS"
              item-title="title"
              item-value="value"
              label="Тип места"
              variant="outlined"
              density="comfortable"
              clearable
              hide-details
            />
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-1">{{ kindTitle }}</div>
        <div class="text-caption text-medium-emphasis mt-3">Радиус пятна: {{ radius }} px</div>
        <v-slider v-model="radius" :min="12" :max="140" :step="1" hide-details density="compact" />
        <div class="text-caption text-medium-emphasis mt-2">Изрезанность контура: {{ irregularity }} %</div>
        <v-slider v-model="irregularity" :min="0" :max="40" :step="1" hide-details density="compact" />
        <v-text-field
          v-model.number="seed"
          type="number"
          min="0"
          label="Зерно контура (0 — случайное)"
          variant="outlined"
          density="comfortable"
          class="mt-2"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="props.submitting" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :loading="props.submitting" @click="submit">Поставить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
