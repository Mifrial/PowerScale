import type { ComputedRef, Ref } from 'vue';
import type { ImageContentBox } from '@/modules/Core/File/Dto/ImageContentBox';
import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneDecorZone } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { sceneRampAttachment, type SceneDeckEnd } from '@/modules/Roleplay/Scene/Service/SceneRampAttachment';

type SceneBoardPatch = Parameters<ReturnType<typeof useSceneDraft>['updateBoard']>[1];
type SceneEnclosurePatch = Parameters<ReturnType<typeof useSceneDraft>['updateEnclosure']>[1];

/** Зависимости команд элементов и полей. */
interface SceneElementCommandsOptions {
  document: SceneEditorDocument;
  state: ReturnType<typeof useSceneDraft>;
  draft: Ref<SceneDraft>;
  tool: Ref<SceneTool>;
  selection: Ref<number[]>;
  selectedElement: ComputedRef<SceneDraftElement | null>;
  outlineTarget: Ref<SceneDecorZone | null>;
  boardPanelKey: Ref<number>;
  error: Ref<string | null>;
  notice: Ref<string | null>;
}

/**
 * Команды карточки элемента и полей: размеры, проёмы, съезды, террейн,
 * перемещение выделения и настройки доски.
 */
export function useSceneElementCommands(options: SceneElementCommandsOptions) {
  /** Одна ширина на все вершины ленты, толщина стены или длина проёма. */
  function setWidthAll(width: number): void {
    if (options.selectedElement.value === null) return;
    options.state.setPathWidthAll(options.selectedElement.value.id, width);
  }

  /** Размер прямоугольника из карточки: мост, настил, террейн. */
  function setRectSize(width: number, height: number): void {
    if (options.selectedElement.value === null) return;
    options.state.setRectSize(options.selectedElement.value.id, width, height);
  }

  /** Вставляет дверь или окно в середину выбранной стены. */
  function insertWallOpening(kind: 'door' | 'window'): void {
    if (options.selectedElement.value === null) return;
    const elementId = options.state.insertOpening(options.selectedElement.value.id, kind);
    if (elementId === null) {
      options.error.value = 'Дверь и окно ставятся в стену';

      return;
    }

    options.notice.value = kind === 'window' ? 'Окно вставлено в стену' : 'Дверь вставлена в стену';
    options.error.value = null;
  }

  /** Сглаживает выделенную фигуру. */
  function smoothShape(): void {
    if (options.selectedElement.value === null) return;
    options.state.smoothShape(options.selectedElement.value.id);
  }

  /** Убирает кривизну выделенной фигуры. */
  function cornerShape(): void {
    if (options.selectedElement.value === null) return;
    options.state.cornerShape(options.selectedElement.value.id);
  }

  /**
   * Приставляет съезд к торцу выбранного моста.
   *
   * Геометрия считается по настилу: высокий конец съезда ложится ровно на торец,
   * длина — 1:3 к подъёму, ширина и скорость наследуются. Так «горбатый» мост
   * собирается из трёх элементов без ручной подгонки координат.
   */
  function attachRamp(end: SceneDeckEnd): void {
    if (options.selectedElement.value === null) return;
    const attachment = sceneRampAttachment(
      options.selectedElement.value,
      options.draft.value.elements,
      options.draft.value.resolution,
      end,
    );
    const definition = options.document.tools.find((item) => item.id === 'ramp');
    if (attachment === null || definition === undefined) {
      options.error.value = 'К этому торцу съезд не поставить: настил лежит на поверхности';

      return;
    }

    options.state.createElement(definition, attachment.shape, attachment.props);
    options.error.value = null;
    options.notice.value = 'Съезд приставлен к торцу';
  }

  /** Заливка поля террейном выбранного шаблона. */
  function fillTerrain(boardId: number, kind: string): void {
    options.state.fillTerrain(kind, boardId);
  }

  /** Растягивает выделенный террейн на всё поле. */
  function stretchTerrain(): void {
    if (options.selectedElement.value === null) return;
    options.state.stretchTerrain(options.selectedElement.value.id);
  }

  function onMove(delta: ScenePoint): void {
    options.state.moveElements(options.selection.value, delta[0], delta[1]);
  }

  function onSelection(ids: number[]): void {
    options.outlineTarget.value = null;
    options.state.select(ids);
  }

  function addBoard(): void {
    options.state.addBoard();
    options.tool.value = 'select';
  }

  function removeBoard(boardId: number): void {
    if (!options.state.removeBoard(boardId)) {
      options.error.value = 'Нельзя удалить последнее поле';
    }
  }

  function renameBoard(boardId: number, name: string): void {
    if (!options.state.renameBoard(boardId, name)) {
      options.error.value = 'Имя поля пустое или уже занято';
      options.boardPanelKey.value += 1;
    }
  }

  function updateBoard(boardId: number, patch: SceneBoardPatch): void {
    options.state.updateBoard(boardId, patch);
  }

  function updateEnclosure(boardId: number, patch: SceneEnclosurePatch): void {
    options.state.updateEnclosure(boardId, patch);
  }

  function updateBackdrop(boardId: number, publicId: string | null, width: number | null, height: number | null): void {
    options.state.setBackdrop(boardId, publicId, width, height);
  }

  function updateElementProps(elementProps: SceneElementProps): void {
    if (options.selectedElement.value === null) return;
    options.state.updateElementProps(options.selectedElement.value.id, elementProps);
  }

  function updateElementScale(value: number): void {
    if (options.selectedElement.value === null) return;
    options.state.setScale(options.selectedElement.value.id, value);
  }

  function rescaleResolution(next: number): void {
    if (options.state.setResolution(next)) {
      options.notice.value = 'Точность изменена: координаты пересчитаны';
      options.error.value = null;

      return;
    }

    options.error.value = 'Точность должна быть степенью двойки от 16 до 1024';
  }

  function updateElementTarget(boardId: number | null): void {
    if (options.selectedElement.value === null) return;
    options.state.setElementTarget(options.selectedElement.value.id, boardId);
  }

  function updateElementAsset(
    publicId: string | null,
    contentBox: ImageContentBox | null,
    preset: SceneElementProps | null,
  ): void {
    const element = options.selectedElement.value;
    if (element === null) return;

    options.state.beginEdit();
    if (preset !== null) {
      options.state.updateElementProps(element.id, { ...element.props, ...preset });
    }
    options.state.setElementAsset(element.id, publicId, contentBox);
    options.state.endEdit();
  }

  function removeSelected(): void {
    options.state.removeSelected();
  }

  return {
    setWidthAll,
    setRectSize,
    insertWallOpening,
    smoothShape,
    cornerShape,
    attachRamp,
    fillTerrain,
    stretchTerrain,
    onMove,
    onSelection,
    addBoard,
    removeBoard,
    renameBoard,
    updateBoard,
    updateEnclosure,
    updateBackdrop,
    updateElementProps,
    updateElementScale,
    rescaleResolution,
    updateElementTarget,
    updateElementAsset,
    removeSelected,
  };
}
