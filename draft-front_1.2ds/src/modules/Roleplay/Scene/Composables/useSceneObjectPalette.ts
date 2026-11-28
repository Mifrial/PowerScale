import { computed, ref } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneDraftBoard } from '@/modules/Roleplay/Scene/Dto/SceneDraftBoard';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { SCENE_ASSET_COLLECTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ASSET_COLLECTIONS';
import { SceneApiError } from '@/modules/Roleplay/Scene/Service/SceneApiError';
import {
  sceneObjectMeta,
  sceneObjectTemplateOf,
  sceneObjectTemplateProps,
} from '@/modules/Roleplay/Scene/Service/SceneObjectTemplate';
import { getAssetApi } from '@/modules/Library/Asset/init';

/** Зависимости палитры готовых объектов. */
interface SceneObjectPaletteOptions {
  document: SceneEditorDocument;
  state: ReturnType<typeof useSceneDraft>;
  draft: Ref<SceneDraft>;
  activeBoard: ComputedRef<SceneDraftBoard | null>;
  selectedElement: ComputedRef<SceneDraftElement | null>;
  tool: Ref<SceneTool>;
  error: Ref<string | null>;
  notice: Ref<string | null>;
}

/**
 * Палитра готовых объектов декора: библиотека, постановка на карту и
 * применение шаблона к выбранному элементу.
 */
export function useSceneObjectPalette(options: SceneObjectPaletteOptions) {
  /** Сохранение декора как объекта библиотеки. */
  const objectSaveOpen = ref(false);
  /** Выбор готового объекта из библиотеки. */
  const objectApplyOpen = ref(false);
  /** Готовые объекты палитры и объект, ждущий клика по карте. */
  const objectList = ref<AssetItem[]>([]);
  const objectListLoading = ref(false);
  const objectListError = ref<string | null>(null);
  const pendingObject = ref<AssetItem | null>(null);

  /** Шаблон выбранного декора: снимок основания, силуэта и скорости. */
  const objectTemplate = computed(() =>
    options.selectedElement.value === null
      ? null
      : sceneObjectTemplateOf(options.selectedElement.value, options.draft.value.resolution),
  );
  const objectMeta = computed(() => (objectTemplate.value === null ? null : sceneObjectMeta(objectTemplate.value)));
  const objectFileId = computed(() => options.selectedElement.value?.assetPublicId ?? null);
  const objectSuggestedName = computed(() => {
    const label = options.selectedElement.value?.props.label?.trim() ?? '';

    return label === '' ? 'Объект' : label;
  });

  /** Открывает диалог сохранения объекта. */
  function startSaveObject(): void {
    if (options.selectedElement.value === null) return;
    if (options.selectedElement.value.assetPublicId === null) {
      options.error.value = 'У декора нет ассета: сначала выберите спрайт';

      return;
    }

    options.error.value = null;
    objectSaveOpen.value = true;
  }

  /** Открывает библиотеку готовых объектов. */
  function startApplyObject(): void {
    if (options.selectedElement.value === null) return;
    options.error.value = null;
    objectApplyOpen.value = true;
  }

  function onObjectSaved(item: AssetItem): void {
    options.notice.value = `Объект «${item.name}» сохранён в библиотеку`;
    void loadObjects();
  }

  /**
   * Готовые объекты коллекции декора.
   *
   * Палитра показывает и общие, и личные записи: объект — это шаблон, а не
   * файл, поэтому делить его по владельцу незачем. Библиотека отдаёт только
   * записи с `meta`, без шаблона ставить нечего.
   */
  async function loadObjects(): Promise<void> {
    objectListLoading.value = true;
    objectListError.value = null;
    try {
      const collection = SCENE_ASSET_COLLECTIONS.decor;
      const [personal, shared] = await Promise.all([
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'personal',
          hasMeta: true,
          limit: 100,
          offset: 0,
        }),
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'shared',
          hasMeta: true,
          limit: 100,
          offset: 0,
        }),
      ]);
      objectList.value = [...personal.items, ...shared.items].sort((left, right) =>
        left.name.localeCompare(right.name, 'ru'),
      );
    } catch (caught) {
      objectListError.value =
        caught instanceof SceneApiError ? caught.message : 'Не удалось загрузить объекты библиотеки';
    } finally {
      objectListLoading.value = false;
    }
  }

  /** Вооружает постановку выбранным объектом. */
  function pickObject(item: AssetItem): void {
    if (sceneObjectTemplateProps(item.meta, options.draft.value.resolution) === null) {
      options.error.value = `У ассета «${item.name}» нет шаблона объекта`;

      return;
    }

    pendingObject.value = item;
    options.tool.value = 'decor';
    options.error.value = null;
    options.notice.value = `Клик по карте поставит «${item.name}»; Esc — отмена`;
  }

  /** Снимает вооружённую постановку. */
  function cancelObject(): void {
    pendingObject.value = null;
    if (options.tool.value === 'decor') {
      options.tool.value = 'select';
    }

    options.notice.value = null;
  }

  /** Ставит объект в точку карты: спрайт и физика одним шагом истории. */
  function placeObject(item: AssetItem, point: ScenePoint): void {
    const definition = options.document.tools.find((entry) => entry.id === 'decor');
    const props = sceneObjectTemplateProps(item.meta, options.draft.value.resolution);
    const board = options.activeBoard.value;
    if (definition === undefined || props === null || board === null) {
      cancelObject();

      return;
    }

    const shape: SceneShape = {
      type: 'point',
      x: Math.min(board.boundWidth, Math.max(0, Math.round(point[0]))),
      y: Math.min(board.boundHeight, Math.max(0, Math.round(point[1]))),
    };

    options.state.beginEdit();
    const elementId = options.state.createElement(definition, shape, props);
    if (elementId !== null && item.filePublicId !== null) {
      options.state.setElementAsset(elementId, item.filePublicId, item.contentBox ?? null);
    }
    options.state.endEdit();

    pendingObject.value = null;
    options.tool.value = 'select';
    options.notice.value = `Объект «${item.name}» поставлен`;
  }

  /** Применяет шаблон объекта: спрайт и физику одним шагом истории. */
  function onObjectPicked(item: AssetItem): void {
    const element = options.selectedElement.value;
    if (element === null) return;
    const props = sceneObjectTemplateProps(item.meta, options.draft.value.resolution);
    if (props === null) {
      options.error.value = `У ассета «${item.name}» нет шаблона объекта`;

      return;
    }

    options.state.beginEdit();
    options.state.updateElementProps(element.id, { ...element.props, ...props });
    if (item.filePublicId !== null) {
      options.state.setElementAsset(element.id, item.filePublicId, item.contentBox ?? null);
    }
    options.state.endEdit();
    options.error.value = null;
    options.notice.value = `Объект «${item.name}» применён`;
  }

  return {
    objectSaveOpen,
    objectApplyOpen,
    objectList,
    objectListLoading,
    objectListError,
    pendingObject,
    objectTemplate,
    objectMeta,
    objectFileId,
    objectSuggestedName,
    startSaveObject,
    startApplyObject,
    onObjectSaved,
    loadObjects,
    pickObject,
    cancelObject,
    placeObject,
    onObjectPicked,
  };
}
