<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Constant;

/**
 * Схема манифеста системы правил: ключи, значения и лимиты.
 */
final class RuleSetManifestSchema
{
    public const CODE_PATTERN = '/^[a-z][a-z0-9_-]{0,63}$/';

    public const FIELD_ICON_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    public const FIELD_COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    public const MAX_CODE_LENGTH = 64;

    public const MAX_TITLE_LENGTH = 255;

    public const MAX_TOKEN_CODE_LENGTH = 64;

    public const MAX_MODES = 32;

    public const MAX_ZONES_PER_MODE = 64;

    public const MAX_TYPES = 64;

    public const MAX_FIELDS_PER_TYPE = 64;

    public const MAX_SLOTS_PER_TYPE = 16;

    public const MAX_TOKEN_TYPES = 256;

    public const MIN_DRAW_COUNT = 1;

    public const MAX_DRAW_COUNT = 100;

    public const MAX_MANUAL_VALUE = 100;

    public const ROOT_KEYS = ['code', 'title', 'modes', 'types', 'tokenTypes'];

    public const MODE_KEYS = ['code', 'title', 'active', 'zones', 'deck'];

    public const MODE_REQUIRED_KEYS = ['code', 'title', 'zones'];

    public const ZONE_KEYS = [
        'code',
        'title',
        'scope',
        'kind',
        'visibility',
        'ownerOnly',
        'active',
        'publicFace',
        'starting',
    ];

    public const ZONE_REQUIRED_KEYS = [
        'code',
        'title',
        'scope',
        'kind',
        'visibility',
        'ownerOnly',
    ];

    public const STARTING_KEYS = ['source', 'count', 'min', 'max', 'shuffle'];

    public const TYPE_KEYS = ['code', 'title', 'active', 'icon', 'groupExpanded', 'fields', 'layout'];

    public const TYPE_REQUIRED_KEYS = ['code', 'title', 'fields', 'layout'];

    public const FIELD_KEYS = ['code', 'title', 'type', 'required', 'active', 'icon', 'color'];

    public const FIELD_REQUIRED_KEYS = ['code', 'title', 'type'];

    public const LAYOUT_SLOT_KEYS = ['slot', 'fields'];

    public const TOKEN_TYPE_KEYS = ['code', 'title', 'active'];

    public const TOKEN_TYPE_REQUIRED_KEYS = ['code', 'title'];

    public const SCOPES = ['seat', 'table'];

    public const ZONE_KINDS = ['deck', 'hand', 'graveyard', 'exile', 'battlefield', 'stack', 'storage'];

    public const ZONE_VISIBILITIES = ['public', 'private'];

    public const STARTING_SOURCES = ['none', 'seatDeck', 'drawFromDeck', 'manual'];

    public const DECK_KEYS = ['sections', 'uniqueField'];

    public const DECK_REQUIRED_KEYS = ['sections'];

    public const DECK_SECTION_KEYS = [
        'code',
        'title',
        'min',
        'max',
        'cardTypes',
        'excludeCardTypes',
        'fieldFilters',
        'maxCopies',
        'targetZone',
        'shuffle',
        'faceUp',
    ];

    public const DECK_SECTION_REQUIRED_KEYS = [
        'code',
        'title',
        'min',
        'max',
        'maxCopies',
        'targetZone',
    ];

    public const MAX_DECK_SECTIONS = 32;

    public const MAX_DECK_SECTION_COUNT = 10000;

    public const MAX_DECK_COPIES = 100;

    public const MAX_FIELD_FILTERS = 16;

    public const FIELD_TYPES = ['text', 'number', 'tags', 'bool', 'image', 'html', 'tokens'];

    public const LAYOUT_SLOTS = ['headerRight', 'art', 'typeLine', 'body', 'corner', 'footer'];

    public const SLOT_FIELD_TYPES = [
        'headerRight' => ['text', 'number', 'tags', 'bool', 'html'],
        'art' => ['image'],
        'typeLine' => ['text', 'number', 'tags', 'bool'],
        'body' => ['text', 'html', 'tokens'],
        'corner' => ['number', 'text', 'bool'],
        'footer' => ['text', 'number', 'tags', 'bool', 'html'],
    ];

    public const SLOTS_ALLOWING_EMPTY_FIELDS = ['headerRight', 'art', 'typeLine'];

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
