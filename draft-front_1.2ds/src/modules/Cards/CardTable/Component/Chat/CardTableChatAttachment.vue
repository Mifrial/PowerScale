<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import type { ChatAttachment } from '@/modules/Messages/Chat/Dto/ChatAttachment';
import type { CardTableChatAttachment as CardTableChatAttachmentPayload } from '@/modules/Cards/CardTable/Dto/Chat/CardTableChatAttachment';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';

const props = defineProps<{
  attachment: ChatAttachment<CardTableChatAttachmentPayload>;
  context?: { openEntity?: (ref: string) => void } | null;
}>();

const router = useRouter();
const label = computed(() =>
  props.attachment.payload.cardId === undefined
    ? CARD_TABLE_CHAT_LABELS.attachmentTable
    : CARD_TABLE_CHAT_LABELS.attachmentCard,
);
const icon = computed(() => (props.attachment.payload.cardId === undefined ? 'mdi-table' : 'mdi-card-text-outline'));

function open(): void {
  const payload = props.attachment.payload;
  const ref = cardTableChatNavigationService.buildEntityRef(payload);
  if (props.context?.openEntity) {
    props.context.openEntity(ref);

    return;
  }
  void router.push({ name: 'CardTable', params: { tableId: payload.tableId } });
}
</script>

<template>
  <v-chip size="small" variant="tonal" :prepend-icon="icon" class="card-table-chat-attachment" @click="open">
    {{ label }}
  </v-chip>
</template>

<style scoped>
.card-table-chat-attachment {
  cursor: pointer;
}
</style>
