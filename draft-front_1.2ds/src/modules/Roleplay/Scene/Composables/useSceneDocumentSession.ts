import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import type { SceneConflict } from '@/modules/Roleplay/Scene/Dto/SceneConflict';
import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { SceneApiError } from '@/modules/Roleplay/Scene/Service/SceneApiError';
import { SCENE_FLOOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FLOOR';

/** Зависимости сессии: документ, черновик и точки сброса после загрузки. */
interface SceneDocumentSessionOptions {
  document: SceneEditorDocument;
  state: ReturnType<typeof useSceneDraft>;
  draft: Ref<SceneDraft>;
  tool: Ref<SceneTool>;
  floorHeight: Ref<number>;
}

/**
 * Сессия документа редактора: загрузка, сохранение, конфликт версий и архив.
 *
 * Все ошибки показываются через общий `error`; конфликт открывает диалог.
 */
export function useSceneDocumentSession(options: SceneDocumentSessionOptions) {
  const loading = ref(true);
  const saving = ref(false);
  const error = ref<string | null>(null);
  const notice = ref<string | null>(null);
  const conflict = ref<SceneConflict | null>(null);
  const archiveOpen = ref(false);
  const archiving = ref(false);

  const errorVisible = computed({
    get: () => error.value !== null,
    set: (value: boolean) => {
      if (!value) error.value = null;
    },
  });
  const noticeVisible = computed({
    get: () => notice.value !== null,
    set: (value: boolean) => {
      if (!value) notice.value = null;
    },
  });
  const canSave = computed(() => options.draft.value.id !== null && !loading.value);

  async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const detail = await options.document.load();
      options.state.reset(detail);
      options.tool.value = 'select';
      options.floorHeight.value = Math.round(Math.max(1, detail.resolution) * SCENE_FLOOR.storeyIpari);
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      loading.value = false;
    }
  }

  async function save(expectedVersion = options.draft.value.version): Promise<void> {
    const id = options.draft.value.id;
    if (id === null) return;

    saving.value = true;
    error.value = null;
    notice.value = null;
    try {
      const detail = await options.document.saveGeometry(id, expectedVersion, options.state.snapshot());
      options.state.reset(detail);
      notice.value = 'Локация сохранена';
    } catch (exception) {
      const found = conflictOf(exception);
      if (found !== null) {
        conflict.value = found;

        return;
      }

      error.value = messageOf(exception);
    } finally {
      saving.value = false;
    }
  }

  function overwrite(): void {
    const current = conflict.value?.currentVersion ?? null;
    conflict.value = null;
    if (current !== null) {
      void save(current);
    }
  }

  function reload(): void {
    conflict.value = null;
    void load();
  }

  async function archive(): Promise<void> {
    archiving.value = true;
    error.value = null;
    try {
      await options.document.archive();
      archiveOpen.value = false;
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      archiving.value = false;
    }
  }

  return {
    loading,
    saving,
    error,
    notice,
    conflict,
    archiveOpen,
    archiving,
    errorVisible,
    noticeVisible,
    canSave,
    load,
    save,
    overwrite,
    reload,
    archive,
  };
}

function conflictOf(exception: unknown): SceneConflict | null {
  if (typeof exception !== 'object' || exception === null) return null;
  const details = (exception as { details?: unknown }).details;
  if (typeof details !== 'object' || details === null) return null;

  const values = details as Record<string, unknown>;
  // Локация отдаёт `currentVersion`, игровая сцена — `currentGeometryVersion`.
  const currentVersion =
    typeof values.currentVersion === 'number'
      ? values.currentVersion
      : typeof values.currentGeometryVersion === 'number'
        ? values.currentGeometryVersion
        : null;
  if (currentVersion === null) return null;

  return {
    currentVersion,
    updatedAt: typeof values.updatedAt === 'number' ? values.updatedAt : 0,
    updatedBy: typeof values.updatedBy === 'number' ? values.updatedBy : null,
  };
}

function messageOf(exception: unknown): string {
  if (exception instanceof SceneApiError) return exception.message;
  if (exception instanceof Error && exception.message !== '') return exception.message;

  return 'Не удалось выполнить действие';
}
