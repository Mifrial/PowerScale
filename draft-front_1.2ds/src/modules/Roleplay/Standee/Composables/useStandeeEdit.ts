import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { getFileApi } from '@/modules/Core/File/init';
import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import {
  STANDEE_BASE_PROFILES,
  STANDEE_HUMANOID_BASE,
} from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_BASE_PROFILES';
import { STANDEE_MIRROR_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_MIRROR_VIEWS';
import { STANDEE_VIEWS } from '@/modules/Roleplay/Standee/Constant/Standee/STANDEE_VIEWS';
import type { StandeeUpdateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeUpdateRequest';
import type { StandeeFrameSourceFile } from '@/modules/Roleplay/Standee/Service/StandeeFrameNormalizer';
import { standeeFrameNormalizer } from '@/modules/Roleplay/Standee/Service/StandeeFrameNormalizer';
import { useStandeeAdminStore } from '@/modules/Roleplay/Standee/Store/standeeAdmin';

/** Черновик геометрии набора в форме редактора. */
interface GeometryDraft {
  canvasWidth: number;
  canvasHeight: number;
  anchorX: number;
  anchorY: number;
  designHeight: number;
  offsetX: number;
  offsetY: number;
  scale: number;
}

function defaults(): GeometryDraft {
  return {
    canvasWidth: 208,
    canvasHeight: 200,
    anchorX: 104,
    anchorY: 192,
    designHeight: 180,
    offsetX: 0,
    offsetY: 0,
    scale: 100,
  };
}

function isAbort(error: unknown): boolean {
  return error instanceof DOMException && error.name === 'AbortError';
}

/** Редактор набора: геометрия, пять обязательных и три опциональных слота, превью и статусы. */
export function useStandeeEdit() {
  const route = useRoute();
  const router = useRouter();
  const store = useStandeeAdminStore();

  const packId = computed(() => Number(route.params.id));
  const pack = computed(() => store.current);
  const loading = ref(false);
  const loadError = ref<string | null>(null);
  const saving = ref(false);
  const uploading = ref(false);
  const actionError = ref<string | null>(null);
  const saveError = ref<string | null>(null);

  const title = ref('');
  const sortOrder = ref(0);
  const isActive = ref(false);
  const isListed = ref(false);
  const geometry = ref<GeometryDraft>(defaults());

  const mode = ref<'source' | 'prepared'>('source');
  const reference = ref<'neck' | 'bbox'>('neck');
  const pendingFiles = ref<Partial<Record<SceneStandeeView, File>>>({});
  const previewView = ref<SceneStandeeView>('front');
  const baseProfileCode = ref('humanoid');

  const allFramesMissing = computed(
    () => pack.value === null || pack.value.missingViews.length === STANDEE_VIEWS.length,
  );

  const previewBase = computed<SceneBase>(
    () =>
      STANDEE_BASE_PROFILES.find((profile) => profile.code === baseProfileCode.value)?.base ?? STANDEE_HUMANOID_BASE,
  );

  const pendingCount = computed(() => STANDEE_VIEWS.filter((view) => pendingFiles.value[view] !== undefined).length);

  /** Заполняет форму из загруженного набора. */
  function fillForm(): void {
    const value = pack.value;
    if (value === null) return;
    title.value = value.title;
    sortOrder.value = value.sortOrder;
    isActive.value = value.isActive;
    isListed.value = value.isListed;
    geometry.value = { ...value.geometry };
  }

  /** Загружает набор по маршруту. */
  async function load(): Promise<void> {
    if (!Number.isFinite(packId.value) || packId.value <= 0) {
      loadError.value = 'Набор не найден';

      return;
    }
    loading.value = true;
    loadError.value = null;
    try {
      await store.fetchPack(packId.value);
      fillForm();
    } catch (caught) {
      if (isAbort(caught)) return;
      loadError.value = 'Не удалось загрузить набор';
    } finally {
      loading.value = false;
    }
  }

  /** Сохраняет название, порядок, геометрию и статусы. */
  async function save(): Promise<void> {
    const value = pack.value;
    if (value === null) return;
    saving.value = true;
    saveError.value = null;
    try {
      await store.updatePack(value.id, {
        title: title.value,
        sortOrder: sortOrder.value,
        isActive: isActive.value,
        isListed: isListed.value,
        ...geometry.value,
      });
      fillForm();
    } catch (caught) {
      if (isAbort(caught)) return;
      saveError.value = caught instanceof Error ? caught.message : 'Не удалось сохранить набор';
    } finally {
      saving.value = false;
    }
  }

  /** Ставит выбранный файл в слот вида. */
  function setPendingFile(view: SceneStandeeView, file: File | null): void {
    const next = { ...pendingFiles.value };
    if (file === null) delete next[view];
    else next[view] = file;
    pendingFiles.value = next;
  }

  /** Убирает выбранные файлы из всех слотов. */
  function clearPendingFiles(): void {
    pendingFiles.value = {};
  }

  /** Нормализует обязательные и выбранные зеркальные слоты, загружает кадры. */
  async function uploadFrames(): Promise<void> {
    const value = pack.value;
    if (value === null) return;
    const entries: StandeeFrameSourceFile[] = [];
    for (const view of STANDEE_VIEWS) {
      const file = pendingFiles.value[view];
      if (file === undefined) {
        actionError.value = `Не выбран кадр «${view}»`;

        return;
      }
      entries.push({ view, file });
    }
    for (const view of STANDEE_MIRROR_VIEWS) {
      const file = pendingFiles.value[view];
      if (file !== undefined) entries.push({ view, file });
    }

    uploading.value = true;
    actionError.value = null;
    try {
      const options =
        mode.value === 'prepared'
          ? ({ mode: 'prepared' } as const)
          : ({
              mode: 'source' as const,
              reference: reference.value,
              canvasWidth: geometry.value.canvasWidth,
              canvasHeight: geometry.value.canvasHeight,
              anchorX: geometry.value.anchorX,
              anchorY: geometry.value.anchorY,
            } as const);
      const normalized =
        options.mode === 'prepared'
          ? await standeeFrameNormalizer.normalizePrepared(entries)
          : await standeeFrameNormalizer.normalizeSource(entries, options);

      if (options.mode === 'prepared' && !allFramesMissing.value) {
        if (
          normalized.canvasWidth !== value.geometry.canvasWidth ||
          normalized.canvasHeight !== value.geometry.canvasHeight
        ) {
          throw new Error(
            `Готовые кадры ${normalized.canvasWidth}×${normalized.canvasHeight} не совпадают с холстом набора ${value.geometry.canvasWidth}×${value.geometry.canvasHeight}`,
          );
        }
      }

      const geometryPatch: StandeeUpdateRequest = {
        offsetX: value.geometry.offsetX,
        offsetY: value.geometry.offsetY,
        scale: value.geometry.scale,
      };
      if (allFramesMissing.value || options.mode === 'prepared') {
        geometryPatch.canvasWidth = normalized.canvasWidth;
        geometryPatch.canvasHeight = normalized.canvasHeight;
        geometryPatch.anchorX = normalized.anchorX;
        geometryPatch.anchorY = normalized.anchorY;
        geometryPatch.designHeight = normalized.designHeight;
      } else {
        geometryPatch.designHeight = Math.max(value.geometry.designHeight, normalized.designHeight);
      }
      await store.updatePack(value.id, geometryPatch);

      for (const frame of normalized.frames) {
        const uploaded = await getFileApi().upload(frame.file);
        await store.replaceFrame(value.id, frame.view, {
          filePublicId: uploaded.publicId,
          meta: frame.meta,
        });
      }
      pendingFiles.value = {};
      const updated = store.current;
      if (updated !== null) geometry.value = { ...updated.geometry };
      previewView.value = 'front';
    } catch (caught) {
      if (isAbort(caught)) return;
      actionError.value = caught instanceof Error ? caught.message : 'Не удалось загрузить кадры';
    } finally {
      uploading.value = false;
    }
  }

  /** Сохраняет переопределения выбранного вида. */
  async function saveViewOverrides(
    view: SceneStandeeView,
    overrides: { offsetX: number | null; offsetY: number | null; scale: number | null },
  ): Promise<void> {
    const value = pack.value;
    const frame = value?.views[view];
    if (value === null || frame === undefined) return;
    actionError.value = null;
    try {
      await store.setFrame(value.id, view, {
        assetId: frame.assetId,
        ...overrides,
      });
    } catch (caught) {
      if (isAbort(caught)) return;
      actionError.value = caught instanceof Error ? caught.message : 'Не удалось сохранить поправки вида';
    }
  }

  /** Снимает набор с выбора, не выключая рендер. */
  async function unlist(): Promise<void> {
    const value = pack.value;
    if (value === null) return;
    actionError.value = null;
    try {
      await store.setListed(value.id, false);
      isListed.value = false;
    } catch (caught) {
      if (isAbort(caught)) return;
      actionError.value = caught instanceof Error ? caught.message : 'Не удалось снять набор с выбора';
    }
  }

  /** Публикует набор: активен и виден в выборе. */
  async function publish(): Promise<void> {
    const value = pack.value;
    if (value === null) return;
    actionError.value = null;
    try {
      await store.updatePack(value.id, {
        title: title.value,
        sortOrder: sortOrder.value,
        isActive: true,
        isListed: true,
        ...geometry.value,
      });
      fillForm();
    } catch (caught) {
      if (isAbort(caught)) return;
      actionError.value = caught instanceof Error ? caught.message : 'Не удалось опубликовать набор';
    }
  }

  /** Отключает набор и уводит к списку. */
  async function disable(): Promise<void> {
    const value = pack.value;
    if (value === null) return;
    actionError.value = null;
    try {
      await store.disable(value.id);
      await router.push('/admin/standees');
    } catch (caught) {
      if (isAbort(caught)) return;
      actionError.value = caught instanceof Error ? caught.message : 'Не удалось отключить набор';
    }
  }

  return {
    packId,
    pack,
    loading,
    loadError,
    saving,
    uploading,
    actionError,
    saveError,
    title,
    sortOrder,
    isActive,
    isListed,
    geometry,
    mode,
    reference,
    pendingFiles,
    pendingCount,
    previewView,
    baseProfileCode,
    previewBase,
    allFramesMissing,
    load,
    save,
    setPendingFile,
    clearPendingFiles,
    uploadFrames,
    saveViewOverrides,
    unlist,
    publish,
    disable,
  };
}
