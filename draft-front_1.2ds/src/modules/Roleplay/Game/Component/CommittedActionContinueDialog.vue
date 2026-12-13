<script setup lang="ts">
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';

defineProps<{
  open: boolean;
  session: CommittedActionSession | null;
  actionName: string;
  availableOd: number;
  busy?: boolean;
  error?: string | null;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  continue: [];
  abort: [];
}>();
</script>

<template>
  <v-dialog :model-value="open" max-width="420" persistent @update:model-value="emit('update:open', $event)">
    <v-card v-if="session">
      <v-card-title>Продолжить действие?</v-card-title>
      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-2">{{ error }}</v-alert>
        <template v-if="availableOd > 0">
          Незавершённое «{{ actionName }}»: осталось {{ session.remainingOd }} ОД, сейчас {{ availableOd }}. Если
          бросишь, потраченные ОД не вернутся и эффекта не будет.
        </template>
        <template v-else>
          Незавершённое «{{ actionName }}»: осталось {{ session.remainingOd }} ОД, а свободных ОД нет. Долг сохранится
          до следующего хода — передайте ход или сорвите действие.
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="emit('abort')">Бросить</v-btn>
        <v-btn v-if="availableOd > 0" color="primary" :loading="busy" @click="emit('continue')"> Продолжить </v-btn>
        <v-btn v-else color="primary" :disabled="busy" @click="emit('update:open', false)">Позже</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
