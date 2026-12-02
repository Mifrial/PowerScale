<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import type { MapLinkTarget } from '@/modules/Roleplay/Map/Dto/MapLinkTarget';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapNodeEdit } from '@/modules/Roleplay/Map/Dto/MapNodeEdit';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import { MAP_NODE_ICON_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_NODE_ICON_OPTIONS';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
  node: MapNode | null;
  mapOptions: MapSummary[];
  submitting: boolean;
  /** Можно превратить точку в площадное место. */
  canMakeCity: boolean;
}>();

const emit = defineEmits<{
  submit: [edit: MapNodeEdit];
  remove: [nodeId: number];
  makeCity: [nodeId: number];
}>();

const canSubmit = computed(() => form.name.trim() !== '');

const linkOptions = computed<MapLinkTarget[]>(() => {
  const options = props.mapOptions.map((candidate) => ({
    id: candidate.id,
    name: candidate.name,
    isArchived: candidate.isArchived,
  }));
  const current = props.node?.linkedMap;
  if (current && !options.some((candidate) => candidate.id === current.id)) options.push(current);

  return options;
});

const form = reactive({
  name: '',
  shortInfo: '',
  publicInfo: '',
  gmInfo: '',
  icon: '',
  linkedMapId: null as number | null,
});

watch(open, (value) => {
  if (!value) return;
  form.name = props.node?.name ?? '';
  form.shortInfo = props.node?.shortInfo ?? '';
  form.publicInfo = props.node?.publicInfo ?? '';
  form.gmInfo = props.node?.gmInfo ?? '';
  form.icon = props.node?.icon ?? '';
  form.linkedMapId = props.node?.linkedMapId ?? null;
});

function submit(): void {
  emit('submit', {
    name: form.name.trim(),
    shortInfo: form.shortInfo.trim(),
    publicInfo: form.publicInfo.trim(),
    gmInfo: form.gmInfo.trim(),
    icon: form.icon.trim(),
    linkedMapId: typeof form.linkedMapId === 'number' ? form.linkedMapId : null,
    linkedMap: getSelectedLink(),
  });
}

/** Видимая цель для немедленного показа в панели до сохранения. */
function getSelectedLink(): MapLinkTarget | null {
  const id = form.linkedMapId;
  if (typeof id !== 'number') return null;
  const found = linkOptions.value.find((candidate) => candidate.id === id);

  return found ?? null;
}

function remove(): void {
  if (props.node) emit('remove', props.node.id);
}

function makeCity(): void {
  if (props.node) emit('makeCity', props.node.id);
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" :persistent="props.submitting">
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">
        {{ props.node ? 'Точка карты' : 'Новая точка' }}
      </v-card-title>
      <v-card-text>
        <p class="text-caption text-medium-emphasis">
          Видимое место с информацией. Площадное место задаётся в карточке объекта или поверхности.
        </p>
        <v-row dense class="mt-2">
          <v-col cols="12" sm="8">
            <v-text-field v-model="form.name" label="Имя" variant="outlined" density="comfortable" />
          </v-col>
          <v-col cols="12" sm="4">
            <v-combobox
              v-model="form.icon"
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
        <v-textarea
          v-model="form.shortInfo"
          label="Короткая информация"
          variant="outlined"
          density="comfortable"
          rows="2"
          class="mt-2"
        />
        <v-textarea
          v-model="form.publicInfo"
          label="Раскрываемая информация"
          variant="outlined"
          density="comfortable"
          rows="2"
          class="mt-2"
        />
        <v-textarea
          v-model="form.gmInfo"
          label="Информация ведущего"
          variant="outlined"
          density="comfortable"
          rows="2"
          class="mt-2"
        />
        <v-autocomplete
          v-model="form.linkedMapId"
          :items="linkOptions"
          item-title="name"
          item-value="id"
          label="Связанная карта"
          variant="outlined"
          density="comfortable"
          clearable
          hide-details
          class="mt-2"
        />
      </v-card-text>
      <v-card-actions>
        <v-btn
          v-if="props.node"
          color="error"
          variant="text"
          :disabled="props.submitting"
          prepend-icon="mdi-delete-outline"
          @click="remove"
        >
          Удалить
        </v-btn>
        <v-btn
          v-if="props.node && props.canMakeCity"
          variant="text"
          :disabled="props.submitting"
          prepend-icon="mdi-city"
          @click="makeCity"
        >
          Сделать городом
        </v-btn>
        <v-spacer />
        <v-btn variant="text" :disabled="props.submitting" @click="open = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" :loading="props.submitting" :disabled="!canSubmit" @click="submit">
          Применить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
