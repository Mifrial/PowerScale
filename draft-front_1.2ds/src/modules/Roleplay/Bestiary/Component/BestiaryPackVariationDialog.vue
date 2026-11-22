<script setup lang="ts">
import { ref, watch } from 'vue';
import type { BestiaryConflict } from '@/modules/Roleplay/Bestiary/Dto/BestiaryConflict';
import { getBestiaryPackApi } from '@/modules/Roleplay/Bestiary/init';

const props = defineProps<{
  packId: number;
  sourceVariationId?: number | null;
  spaceId: number;
  revision: number;
}>();

const emit = defineEmits<{
  close: [];
  created: [variationId: number];
  conflicts: [conflicts: BestiaryConflict[], choices: Record<string, unknown>];
}>();

const busy = ref(false);
const message = ref<string | null>(null);
const open = ref(true);

watch(open, (value) => {
  if (!value) emit('close');
});

async function create(): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    const result = await getBestiaryPackApi().createVariation(
      props.packId,
      props.sourceVariationId ?? null,
      props.spaceId,
      props.revision,
    );
    if (result.variation) {
      emit('created', result.variation.id);

      return;
    }
    emit('conflicts', result.conflicts ?? [], result.choices ?? {});
    message.value = 'Есть конфликты авто-peremap, требующие правки';
  } catch (exception) {
    message.value = exception instanceof Error ? exception.message : 'Не удалось создать вариацию';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="520">
    <v-card>
      <v-card-title>Вариация под ревизию {{ revision }}</v-card-title>
      <v-card-text>
        <v-alert v-if="message" type="warning" variant="tonal">{{ message }}</v-alert>
        <p>Будет создана новая вариация пака #{{ packId }} под выбранную ревизию.</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">Отмена</v-btn>
        <v-btn color="primary" :loading="busy" @click="create">Создать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
