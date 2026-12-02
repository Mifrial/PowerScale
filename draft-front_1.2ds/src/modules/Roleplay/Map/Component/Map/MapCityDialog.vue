<script setup lang="ts">
import { ref, watch } from 'vue';
import type { MapCityDefaults } from '@/modules/Roleplay/Map/Dto/MapCityDefaults';
import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';
import { MAP_NODE_ICON_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_NODE_ICON_OPTIONS';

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
const radius = ref(55);
const irregularity = ref(12);
const rings = ref(1);
const gates = ref(4);
const citadel = ref(true);
const suburb = ref(true);
const density = ref(120);
const seed = ref(0);

function reset(): void {
  placeName.value = props.name;
  placeIcon.value = props.icon || 'mdi-city';
  radius.value = props.defaults.radius;
  irregularity.value = props.defaults.irregularity;
  rings.value = props.defaults.rings;
  gates.value = props.defaults.gates;
  citadel.value = props.defaults.citadel;
  suburb.value = props.defaults.suburb;
  density.value = props.defaults.density;
  seed.value = 0;
}

watch(open, (value) => {
  if (value) reset();
});

function submit(): void {
  emit('submit', {
    name: placeName.value.trim() || 'Город',
    icon: placeIcon.value.trim(),
    radius: clamp(radius.value, 16, 240),
    irregularity: clamp(irregularity.value, 0, 40),
    rings: clamp(rings.value, 0, 2),
    gates: clamp(gates.value, 0, 6),
    citadel: citadel.value,
    suburb: suburb.value,
    density: clamp(density.value, 0, 200),
    seed: Math.max(0, Math.round(seed.value || 0)),
  });
}

function clamp(value: number, min: number, max: number): number {
  if (!Number.isFinite(value)) return min;

  return Math.min(max, Math.max(min, Math.round(value)));
}
</script>

<template>
  <v-dialog v-model="open" max-width="560" :persistent="props.submitting">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">Город на карте</v-card-title>
      <v-card-text>
        <p class="text-caption text-medium-emphasis mb-3">
          Город — обычные области и узел места: пятно, кольца стен, цитадель и посад. После вставки их можно править как
          любую геометрию; отмена убирает весь штамп одним шагом.
        </p>
        <v-row dense>
          <v-col cols="12" sm="8">
            <v-text-field v-model="placeName" label="Название" variant="outlined" density="comfortable" autofocus />
          </v-col>
          <v-col cols="12" sm="4">
            <v-combobox
              v-model="placeIcon"
              :items="MAP_NODE_ICON_OPTIONS"
              item-title="title"
              item-value="value"
              label="Иконка"
              variant="outlined"
              density="comfortable"
              clearable
              hide-details
            />
          </v-col>
        </v-row>
        <div class="text-caption text-medium-emphasis mt-2">Радиус стены: {{ radius }} px</div>
        <v-slider v-model="radius" :min="16" :max="160" :step="1" hide-details density="compact" />
        <div class="text-caption text-medium-emphasis mt-2">Изрезанность контура: {{ irregularity }} %</div>
        <v-slider v-model="irregularity" :min="0" :max="40" :step="1" hide-details density="compact" />
        <div class="text-caption text-medium-emphasis mt-2">Плотность застройки: {{ density }}</div>
        <v-slider v-model="density" :min="20" :max="200" :step="5" hide-details density="compact" />
        <v-row dense class="mt-2">
          <v-col cols="6">
            <v-select
              v-model="rings"
              :items="[
                { title: 'Без стен', value: 0 },
                { title: 'Одно кольцо', value: 1 },
                { title: 'Два кольца', value: 2 },
              ]"
              label="Кольца стен"
              variant="outlined"
              density="comfortable"
              hide-details
            />
          </v-col>
          <v-col cols="6">
            <v-select
              v-model="gates"
              :items="[0, 1, 2, 3, 4, 5, 6]"
              label="Ворота"
              variant="outlined"
              density="comfortable"
              hide-details
            />
          </v-col>
        </v-row>
        <v-switch v-model="citadel" label="Цитадель" color="primary" density="compact" hide-details class="mt-2" />
        <v-switch v-model="suburb" label="Посад за стеной" color="primary" density="compact" hide-details />
        <v-text-field
          v-model.number="seed"
          type="number"
          min="0"
          label="Зерно раскладки (0 — случайное)"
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
