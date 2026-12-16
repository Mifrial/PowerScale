<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Constant;

/**
 * Схема манифеста системы правил: ключи, значения и лимиты.
 */
final class RuleSetManifestSchema
{
    public const CODE_PATTERN = '/^[a-z][a-z0-9_-]{0,63}$/';

    public const MAX_CODE_LENGTH = 64;

    public const MAX_TITLE_LENGTH = 255;

    public const MAX_TOKEN_CODE_LENGTH = 64;

    public const MAX_MODES = 32;

    public const MAX_ZONES_PER_MODE = 64;

    public const MAX_TYPES = 64;

    public const MAX_FIELDS_PER_TYPE = 64;

    public const MAX_BLOCKS_PER_TYPE = 16;

    public const MAX_TOKEN_TYPES = 256;

    public const MIN_DRAW_COUNT = 1;

    public const MAX_DRAW_COUNT = 100;

    public const MAX_MANUAL_VALUE = 100;

    public const ROOT_KEYS = ['code', 'title', 'modes', 'types', 'tokenTypes'];

    public const MODE_KEYS = ['code', 'title', 'active', 'zones'];

    public const MODE_REQUIRED_KEYS = ['code', 'title', 'zones'];

    public const ZONE_KEYS = [
        'code',
        'title',
        'scope',
        'kind',
        'visibility',
        'ownerOnly',
        'active',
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

    public const TYPE_KEYS = ['code', 'title', 'active', 'fields', 'layout'];

    public const TYPE_REQUIRED_KEYS = ['code', 'title', 'fields', 'layout'];

    public const FIELD_KEYS = ['code', 'title', 'type', 'required', 'active'];

    public const FIELD_REQUIRED_KEYS = ['code', 'title', 'type'];

    public const LAYOUT_BLOCK_KEYS = ['block', 'fields'];

    public const TOKEN_TYPE_KEYS = ['code', 'title', 'active'];

    public const TOKEN_TYPE_REQUIRED_KEYS = ['code', 'title'];

    public const SCOPES = ['seat', 'table'];

    public const ZONE_KINDS = ['deck', 'hand', 'graveyard', 'exile', 'battlefield', 'stack', 'storage'];

    public const ZONE_VISIBILITIES = ['public', 'private'];

    public const STARTING_SOURCES = ['none', 'seatDeck', 'drawFromDeck', 'manual'];

    public const FIELD_TYPES = ['text', 'number', 'tags', 'bool', 'image', 'html'];

    public const LAYOUT_BLOCKS = ['header', 'art', 'stats', 'tags', 'body', 'footer'];

    public const BLOCK_FIELD_TYPES = [
        'header' => ['text', 'number', 'tags', 'bool', 'html'],
        'art' => ['image'],
        'stats' => ['number', 'text', 'bool'],
        'tags' => ['tags', 'bool'],
        'body' => ['text', 'html'],
        'footer' => ['text', 'number', 'tags', 'bool', 'html'],
    ];

    public const BLOCKS_ALLOWING_EMPTY_FIELDS = ['header', 'art'];

    /**
     * Запрещает экземпляр.
     *
     * @return void
     */
    private function __construct()
    {
    }
}
