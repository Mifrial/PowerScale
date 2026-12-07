<script setup lang="ts">
import { useSpaceRevision } from '@/modules/Roleplay/RuleSpace/init';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { getMechanicApi } from '@/modules/Roleplay/Mechanic/init';
import { gameChatRulesContextService } from '@/modules/Roleplay/Game/Service/Instance/gameChatRulesContextService';
import { gameNoteContextService } from '@/modules/Roleplay/Game/Service/Instance/gameNoteContextService';

import { useCurrentUser } from '@/modules/Core/User/init';
import { useAbortable } from '@/modules/Core/Engine/Composables/useAbortable';
import { gameAccessService } from '@/modules/Roleplay/Game/Service/Instance/gameAccessService';

import OverviewTab from '@/modules/Roleplay/Game/Component/Detail/OverviewTab.vue';
import MembersTab from '@/modules/Roleplay/Game/Component/Detail/MembersTab.vue';
import CharactersTab from '@/modules/Roleplay/Game/Component/Detail/CharactersTab.vue';
import ModerateTab from '@/modules/Roleplay/Game/Component/Detail/ModerateTab.vue';
import NpcsTab from '@/modules/Roleplay/Game/Component/Detail/NpcsTab.vue';
import LootTab from '@/modules/Roleplay/Game/Component/Detail/LootTab.vue';
import ChronicleTab from '@/modules/Roleplay/Game/Component/Detail/ChronicleTab.vue';
import GameChatTab from '@/modules/Roleplay/Game/Component/Detail/GameChatTab.vue';
import GameScenesTab from '@/modules/Roleplay/Game/Component/Scene/GameScenesTab.vue';
import GameMapsTab from '@/modules/Roleplay/Game/Component/Map/GameMapsTab.vue';
import { ChatThread, chatInlineRendererContext } from '@/modules/Messages/Chat/init';
import type { ChatRulesContext } from '@/modules/Messages/Chat/Dto/ChatRulesContext';
import type { GameJoinRequest } from '@/modules/Roleplay/Game/Dto/GameJoinRequest';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import { UserProfileSlider } from '@/modules/Core/User/init';
import { NotesSlider } from '@/modules/Messages/Notes/init';

const route = useRoute();
const router = useRouter();
const store = useGameStore();
const { currentUser } = useCurrentUser();
const spaceRevision = useSpaceRevision();
const { signal } = useAbortable();

/** Вкладки карточки игры, у каждой свой путь `/games/:id/<tab>`. */
const GAME_TABS = [
  'overview',
  'game-chat',
  'members',
  'characters',
  'moderate',
  'npcs',
  'loot',
  'chronicle',
  'discussion',
  'scenes',
  'maps',
] as const;

type GameTab = (typeof GAME_TABS)[number];

const activeTab = computed<GameTab>({
  get: () => {
    const raw = route.params.tab;
    const tab = typeof raw === 'string' ? raw : 'overview';

    return (GAME_TABS as readonly string[]).includes(tab) ? (tab as GameTab) : 'overview';
  },
  set: (tab) => {
    const id = route.params.id;
    if (tab === 'overview') {
      if (route.params.tab !== undefined) void router.replace({ name: 'GameDetail', params: { id } });

      return;
    }

    if (route.params.tab !== tab) {
      void router.replace({ name: 'GameDetail', params: { id, tab } });
    }
  },
});

const ownerSliderOpen = ref(false);
const ownerSliderUserId = ref<number | null>(null);

function openOwnerProfile(): void {
  ownerSliderUserId.value = detail.value?.game.ownerId ?? null;
  ownerSliderOpen.value = true;
}

const detail = computed(() => store.currentGame);
const detailError = computed(() => store.detailError);
const detailLoading = computed(() => store.detailLoading);

const spaceName = ref<string | null>(null);

// Контекст правил обсуждения игры (ревизия игры): чипы, «Вставить ссылку», броски.
const discussionRules = ref<Rule[]>([]);
const discussionMechanics = ref<Mechanic[]>([]);
const discussionError = ref<string | null>(null);
const discussionLoading = ref(false);
const discussionContext = computed<ChatRulesContext>(() =>
  gameChatRulesContextService.buildChatRulesContext(
    discussionRules.value,
    discussionMechanics.value,
    detail.value?.game.spaceId,
    detail.value?.game.rulesRevision,
    detail.value?.game.spaceCode,
  ),
);

const discussionInline = computed(() => chatInlineRendererContext(discussionContext.value));
// Ссылки в заметках игры: правила ревизии + персонажи и активные НПС этой игры.
const notesContext = computed(() =>
  gameNoteContextService.build({
    rules: discussionRules.value,
    mechanics: discussionMechanics.value,
    spaceId: detail.value?.game.spaceId ?? null,
    spaceCode: detail.value?.game.spaceCode ?? null,
    rulesRevision: detail.value?.game.rulesRevision ?? null,
    gameId: detail.value?.game.id ?? 0,
  }),
);
const notesInline = computed(() => notesContext.value.inlineContext);
const notesSources = computed(() => notesContext.value.tokenSources);

const gameId = computed(() => {
  const raw = route.params.id;
  if (typeof raw !== 'string') return Number.NaN;

  return Number(raw);
});

const memberIds = computed(() => detail.value?.members?.map((member) => member.userId) ?? []);

// Заявки на вступление: текущий пользователь и его статус (для не-участников).
const joinRequests = ref<GameJoinRequest[]>([]);
const requesting = ref(false);
const joinError = ref<string | null>(null);
const notesOpen = ref(false);

const myJoinRequest = computed(() => {
  const user = currentUser.value;
  if (!user) return null;

  return joinRequests.value.find((request) => request.userId === user.id) ?? null;
});

/** Активная (на рассмотрении) заявка текущего пользователя. */
const myPendingJoinRequest = computed(() => (myJoinRequest.value?.status === 'pending' ? myJoinRequest.value : null));

const isMember = computed(() => gameAccessService.isGameParticipant(currentUser.value, detail.value));

const canRequestJoin = computed(() => {
  const current = detail.value;
  const user = currentUser.value;
  if (!current || !user || isMember.value) return false;
  if (myPendingJoinRequest.value) return false;
  const policy = current.game.joinPolicy;

  return policy === 'anyone' || policy === 'friends';
});

const canView = computed(() => {
  const current = detail.value;
  if (!current) return false;

  return gameAccessService.canViewGame(currentUser.value, current.game, memberIds.value);
});

const canManageMembers = computed(() => {
  const current = detail.value;
  if (!current) return false;

  return gameAccessService.canEditGame(currentUser.value, current);
});

const canEdit = computed(() => canManageMembers.value);

const canModerate = computed(() => {
  const current = detail.value;
  if (!current) return false;

  return gameAccessService.canModerateGame(currentUser.value, current);
});

// Прямое добавление участника — только владелец игры / глобальный админ (ведущие — по приглашению).
const canAddMembers = computed(() => {
  const current = detail.value;
  if (!current) return false;

  return gameAccessService.canAddGameMember(currentUser.value, current);
});

// Участник игры (для подачи персонажа): владелец/ведущий/игрок.
const canSubmitCharacter = computed(() => isMember.value);

async function load(): Promise<void> {
  const id = gameId.value;
  if (!Number.isFinite(id) || id <= 0) {
    router.replace({ name: 'NotFound' });

    return;
  }
  store.clearCurrent();
  joinRequests.value = [];
  joinError.value = null;
  const loaded = await store.fetchGame(id, signal.value);
  if (
    loaded &&
    !gameAccessService.canViewGame(
      currentUser.value,
      loaded.game,
      loaded.members.map((member) => member.userId),
    )
  ) {
    router.replace({ name: 'NotFound' });
  }
  // game.getJoinRequests — список для ведущего; игрок получает GAME_NOT_FOUND.
  if (loaded && gameAccessService.canModerateGame(currentUser.value, loaded)) {
    try {
      joinRequests.value = await getGameApi().getJoinRequests(id);
    } catch {
      joinRequests.value = [];
    }
  }
}

/** Заявка на вступление в игру (по политике «любой желающий/друзья»). */
async function requestJoin(): Promise<void> {
  const id = gameId.value;
  if (!Number.isFinite(id)) return;
  requesting.value = true;
  joinError.value = null;
  try {
    const created = await getGameApi().requestJoinGame(id);
    joinRequests.value = [...joinRequests.value, created];
  } catch (e) {
    joinError.value = e instanceof Error ? e.message : 'Не удалось подать заявку';
  } finally {
    requesting.value = false;
  }
}

// Имя пространства для ссылки «Правила» берём из загруженной ревизии (fetchRevision, кэш без syncFromContext).
async function loadSpaceName(spaceId: number, revision: number, abortSignal: AbortSignal): Promise<void> {
  try {
    const revisionResult = await spaceRevision.fetchRevision(spaceId, revision, abortSignal);
    spaceName.value = revisionResult.spaceName;
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return;
    spaceName.value = null;
  }
}

function retry(): void {
  void load();
}

/** Контекст правил обсуждения игры: ревизия игры + механики (чипы/ссылки/броски). */
async function loadDiscussionContext(): Promise<void> {
  const current = detail.value;
  if (!current) return;
  discussionLoading.value = true;
  discussionError.value = null;
  try {
    const revision = await spaceRevision.fetchRevision(current.game.spaceId, current.game.rulesRevision, signal.value);
    discussionRules.value = revision.rules;
    discussionMechanics.value = await getMechanicApi().getMechanics(signal.value);
  } catch (caught) {
    if (caught instanceof DOMException && caught.name === 'AbortError') return;
    discussionRules.value = [];
    discussionMechanics.value = [];
    discussionError.value = 'Не удалось загрузить правила обсуждения';
  } finally {
    discussionLoading.value = false;
  }
}

watch(() => route.params.id, load, { immediate: true });

watch(activeTab, (tab) => {
  if (tab === 'discussion') void loadDiscussionContext();
});

watch(isMember, (member) => {
  if (!member && activeTab.value === 'game-chat') activeTab.value = 'overview';
});

// Сцены — инструмент ведущего: прямой URL без прав уводит на обзор.
watch([detail, canManageMembers, activeTab], ([loaded, canManage, tab]) => {
  if (loaded !== null && !canManage && tab === 'scenes') activeTab.value = 'overview';
});

// Карты — тоже инструмент ведущего: прямой URL без прав уводит на обзор.
watch([detail, canManageMembers, activeTab], ([loaded, canManage, tab]) => {
  if (loaded !== null && !canManage && tab === 'maps') activeTab.value = 'overview';
});

watch(detail, (value) => {
  if (!value?.game) {
    spaceName.value = null;

    return;
  }
  void loadSpaceName(value.game.spaceId, value.game.rulesRevision, signal.value);
});
</script>

<template>
  <v-container :fluid="activeTab === 'game-chat'">
    <div v-if="detailError" class="text-center pa-8">
      <v-icon icon="mdi-alert-circle" size="64" color="error" class="mb-4" />
      <p class="text-body-1 mb-4">{{ detailError }}</p>
      <v-btn color="primary" @click="retry">Попробовать снова</v-btn>
    </div>

    <div v-else-if="detailLoading || !detail" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate width="2" size="28" color="primary" />
    </div>

    <template v-else-if="canView && detail">
      <Teleport to="#editor-actions" defer>
        <v-btn
          v-if="isMember && detail.game.sessionRunning"
          variant="flat"
          color="primary"
          size="small"
          prepend-icon="mdi-play-circle-outline"
          :to="{ name: 'GameSession', params: { id: detail.game.id } }"
        >
          Играть
        </v-btn>
        <v-btn variant="tonal" size="small" prepend-icon="mdi-note-text-outline" @click="notesOpen = true">
          Заметки
        </v-btn>
        <v-btn
          v-if="canRequestJoin"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-account-arrow-right"
          :loading="requesting"
          @click="requestJoin"
        >
          Подать заявку
        </v-btn>
        <v-chip v-else-if="myPendingJoinRequest" color="info" variant="tonal" size="small">
          Заявка на рассмотрении
        </v-chip>
        <v-btn
          v-if="canEdit"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-pencil"
          :to="`/games/${detail.game.id}/edit`"
        >
          Настройки
        </v-btn>
      </Teleport>

      <v-alert v-if="joinError" type="error" variant="tonal" density="compact" class="mb-4">{{ joinError }}</v-alert>

      <v-tabs v-model="activeTab" color="primary" class="mb-2" density="compact" show-arrows>
        <v-tab value="overview">Обзор</v-tab>
        <v-tab v-if="isMember" value="game-chat">Чат игры</v-tab>
        <v-tab value="members">Участники</v-tab>
        <v-tab value="characters">Персонажи</v-tab>
        <v-tab v-if="canModerate" value="moderate">Модерация</v-tab>
        <v-tab value="npcs">НПС</v-tab>
        <v-tab value="loot">Добыча</v-tab>
        <v-tab value="chronicle">Летопись</v-tab>
        <v-tab value="discussion">Обсуждение</v-tab>
        <v-tab v-if="canManageMembers" value="scenes">Сцены</v-tab>
        <v-tab v-if="canManageMembers" value="maps">Карты</v-tab>
      </v-tabs>

      <v-window v-model="activeTab">
        <v-window-item value="overview">
          <OverviewTab :detail="detail" :space-name="spaceName" @open-owner="openOwnerProfile" />
        </v-window-item>
        <v-window-item v-if="isMember" value="game-chat">
          <!-- Живой игровой чат; монтируем только при открытой вкладке (D7) -->
          <GameChatTab
            v-if="activeTab === 'game-chat'"
            :active="activeTab === 'game-chat'"
            :detail="detail"
            :can-edit="canManageMembers"
          />
        </v-window-item>
        <v-window-item value="members">
          <MembersTab
            :detail="detail"
            :can-manage="canManageMembers"
            :can-add-members="canAddMembers"
            :active="activeTab === 'members'"
          />
        </v-window-item>
        <v-window-item value="characters">
          <CharactersTab
            :active="activeTab === 'characters'"
            :game-id="detail.game.id"
            :game-space-id="detail.game.spaceId"
            :game-space-code="detail.game.spaceCode"
            :game-rules-revision="detail.game.rulesRevision"
            :game-os-limit="detail.osPointsLimit"
            :game-or-limit="detail.orPointsLimit"
            :game-money-limit="detail.moneyLimit"
            :can-submit="canSubmitCharacter"
            :can-manage="canManageMembers"
            :members="detail.members"
            :space-id="detail.game.spaceId"
            :rules-revision="detail.game.rulesRevision"
            :session-running="detail.game.sessionRunning"
          />
        </v-window-item>
        <v-window-item v-if="canModerate" value="moderate">
          <ModerateTab
            :active="activeTab === 'moderate'"
            :game-id="detail.game.id"
            :space-id="detail.game.spaceId"
            :rules-revision="detail.game.rulesRevision"
          />
        </v-window-item>
        <v-window-item value="npcs">
          <NpcsTab
            :active="activeTab === 'npcs'"
            :game-id="detail.game.id"
            :can-manage="canManageMembers"
            :is-member="canSubmitCharacter"
            :members="detail.members"
            :space-id="detail.game.spaceId"
            :space-code="detail.game.spaceCode"
            :rules-revision="detail.game.rulesRevision"
          />
        </v-window-item>
        <v-window-item value="loot">
          <LootTab
            :active="activeTab === 'loot'"
            :game-id="detail.game.id"
            :can-manage="canManageMembers"
            :is-member="canSubmitCharacter"
            :space-id="detail.game.spaceId"
            :rules-revision="detail.game.rulesRevision"
          />
        </v-window-item>
        <v-window-item value="chronicle">
          <ChronicleTab :active="activeTab === 'chronicle'" :game-id="detail.game.id" :can-manage="canManageMembers" />
        </v-window-item>
        <v-window-item v-if="canManageMembers" value="scenes">
          <!-- Сцены — инструмент ведущего; игроки увидят сцену на игре, когда она запущена. -->
          <GameScenesTab v-if="activeTab === 'scenes'" :game-id="detail.game.id" :can-edit="canManageMembers" />
        </v-window-item>
        <v-window-item v-if="canManageMembers" value="maps">
          <!-- Набор карт игры: что игроки увидят в play-режиме. -->
          <GameMapsTab
            v-if="activeTab === 'maps'"
            :game-id="detail.game.id"
            :owner-id="detail.game.ownerId"
          />
        </v-window-item>
        <v-window-item value="discussion">
          <!-- Чат живёт в глобальном чат-сторе; монтируем вкладку только при открытии, чтобы освобождать чат при уходе (D7) -->
          <div v-if="activeTab === 'discussion'">
            <div v-if="discussionLoading" class="d-flex justify-center pa-2">
              <v-progress-circular indeterminate width="2" size="24" color="primary" />
            </div>
            <div v-else-if="discussionError" class="pa-4">
              <div class="text-error text-body-2 mb-2">{{ discussionError }}</div>
              <v-btn variant="tonal" color="primary" size="small" @click="loadDiscussionContext">
                Попробовать снова
              </v-btn>
            </div>
            <ChatThread
              :chat-id="detail.discussionChatId"
              :renderer-context="discussionInline"
              :token-sources="discussionContext.tokenSources"
              :process-attachments="discussionContext.processAttachments"
              empty-label="Обсуждение доступно в мессенджере"
            />
          </div>
        </v-window-item>
      </v-window>
    </template>
  </v-container>

  <NotesSlider
    v-if="detail"
    v-model:open="notesOpen"
    host-type="game"
    :host-id="detail.game.id"
    :title="detail.game.name"
    :inline-context="notesInline"
    :token-sources="notesSources"
  />

  <UserProfileSlider v-model:open="ownerSliderOpen" :user-id="ownerSliderUserId" />
</template>

<style scoped>
.v-window {
  min-width: 0;
}
:deep(.v-window-item) {
  width: 100%;
  min-width: 0;
}

/* Лёгкий бордер вокруг всех блоков карточки игры (описание, правила, теги, прочее, участники и т.д.) */
:deep(.v-card) {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}
</style>
