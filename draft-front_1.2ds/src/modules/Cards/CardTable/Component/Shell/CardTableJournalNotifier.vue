<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useChatStore } from '@/modules/Messages/Chat/init';
import { cardTableJournalNoticeService } from '@/modules/Cards/CardTable/Service/Instance/cardTableJournalNoticeService';

const props = withDefaults(
  defineProps<{
    chatId: number | null;
    paused?: boolean;
  }>(),
  { paused: false },
);

const emit = defineEmits<{ open: [] }>();

const chatStore = useChatStore();
const notice = ref('');
const noticeOpen = ref(false);
let lastMessageId: number | null = null;
let noticeTimer: ReturnType<typeof setTimeout> | null = null;

/**
 * Следит за журналом стола: новое сообщение показывается всплывашкой,
 * следующее заменяет предыдущую. История при открытии панели не всплывает.
 */
watch(
  () => {
    const messages = props.chatId === null ? [] : chatStore.messagesOf(props.chatId);

    return `${messages.length}:${messages[messages.length - 1]?.id ?? 0}`;
  },
  () => {
    const messages = props.chatId === null ? [] : chatStore.messagesOf(props.chatId);
    const next = cardTableJournalNoticeService.getNext(messages, lastMessageId);
    if (next === null) return;
    lastMessageId = next.messageId;
    if (props.paused || next.text === null) return;
    showNotice(next.text);
  },
  { immediate: true },
);

function showNotice(text: string): void {
  notice.value = text;
  noticeOpen.value = true;
  if (noticeTimer !== null) clearTimeout(noticeTimer);
  noticeTimer = setTimeout(() => {
    noticeOpen.value = false;
  }, 5000);
}

function openJournal(): void {
  noticeOpen.value = false;
  emit('open');
}

onMounted(() => chatStore.startSync());

onBeforeUnmount(() => {
  chatStore.stopSync();
  if (noticeTimer !== null) clearTimeout(noticeTimer);
});
</script>

<template>
  <v-snackbar v-model="noticeOpen" :timeout="-1" location="bottom" color="surface" class="journal-notice">
    <span class="journal-notice__text">{{ notice }}</span>
    <template #actions>
      <v-btn size="small" variant="text" @click="openJournal">Открыть</v-btn>
      <v-btn size="small" variant="text" @click="noticeOpen = false">Закрыть</v-btn>
    </template>
  </v-snackbar>
</template>

<style scoped>
/* v-snackbar вешает class на полноэкранный overlay: фон задаётся color="surface",
   иначе затемняется и скрывается весь стол под уведомлением. */
.journal-notice {
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
}

.journal-notice__text {
  overflow: hidden;
  display: block;
  max-height: 2.6em;
}
</style>
