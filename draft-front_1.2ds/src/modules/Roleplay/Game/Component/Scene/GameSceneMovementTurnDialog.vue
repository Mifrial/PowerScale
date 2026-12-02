<script setup lang="ts">
defineProps<{
  open: boolean;
  /** Сколько ходов займёт маршрут. */
  turns: number;
}>();

defineEmits<{
  'update:open': [open: boolean];
  stop: [];
  'no-stop': [];
  cancel: [];
}>();
</script>

<template>
  <v-dialog :model-value="open" max-width="480" @update:model-value="$emit('update:open', $event)">
    <v-card>
      <v-card-title>До цели не дойдёте в этот ход</v-card-title>
      <v-card-text>
        Нужно {{ turns }} хода. Первый вариант исполняет только текущий ход и закрывает процесс движения. Второй
        оставляет процесс открытым, чтобы продолжить остаток в следующий ход.
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" @click="$emit('cancel')">Отмена</v-btn>
        <v-spacer />
        <v-btn variant="tonal" @click="$emit('no-stop')">Не останавливаться</v-btn>
        <v-btn color="primary" variant="flat" @click="$emit('stop')">Пройти и остановиться</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
