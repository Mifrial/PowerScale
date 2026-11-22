<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useSpaceCatalog, useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';

const props = defineProps<{ packId: number; variations: BestiaryPackVariation[] }>();

const emit = defineEmits<{
  close: [];
  created: [variationId: number];
}>();

const catalog = useSpaceCatalog();
const revisions = useSpaceRevision();
const open = ref(true);
const busy = ref(false);
const message = ref<string | null>(null);
const spaceId = ref<number | null>(null);
const revision = ref<number>(1);
const revisionItems = ref<number[]>([]);
const sourceVariationId = ref<number | null>(null);

const spaceItems = computed(() =>
  catalog.spaces.value.map((space) => ({ title: space.name || space.code, value: space.id })),
);
const sourceItems = computed(() => [
  { title: 'Пустая вариация', value: null },
  ...props.variations.map((variation) => ({
    title: `${variation.spaceName || variation.spaceCode} · ревизия ${variation.revision}`,
    value: variation.id,
  })),
]);
const canCreate = computed(() => spaceId.value !== null && revision.value >= 1);

watch(open, (value) => {
  if (!value) emit('close');
});

onMounted(async () => {
  await catalog.fetchSpaces();
  const first = catalog.spaces.value[0];
  if (first !== undefined && spaceId.value === null) {
    spaceId.value = first.id;
  }
});

watch(spaceId, async (id) => {
  if (id === null) return;
  try {
    const meta = await revisions.fetchRevisionsMeta(id);
    revisionItems.value = meta.map((entry) => entry.revision).sort((left, right) => right - left);
    revision.value = revisionItems.value[0] ?? 1;
  } catch {
    revisionItems.value = [];
  }
});

async function create(): Promise<void> {
  const id = spaceId.value;
  if (id === null || !canCreate.value) return;
  busy.value = true;
  message.value = null;
  try {
    const result = await getBestiaryPackApi().createVariation(
      props.packId,
      sourceVariationId.value,
      id,
      revision.value,
    );
    if (result.variation) {
      emit('created', result.variation.id);

      return;
    }
    message.value = 'Есть конфликты авто-remap, требующие правки';
  } catch (exception) {
    message.value = exception instanceof Error ? exception.message : 'Не удалось создать вариацию';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560">
    <v-card>
      <v-card-title>Новая вариация</v-card-title>
      <v-card-text class="d-flex flex-column ga-4">
        <v-alert v-if="message" type="warning" variant="tonal">{{ message }}</v-alert>
        <v-alert v-if="catalog.error.value" type="error" variant="tonal">{{ catalog.error.value }}</v-alert>
        <v-select v-model="spaceId" :items="spaceItems" label="Пространство" />
        <v-select v-model="revision" :items="revisionItems" label="Ревизия" />
        <v-select v-model="sourceVariationId" :items="sourceItems" label="Источник" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" :disabled="!canCreate" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
