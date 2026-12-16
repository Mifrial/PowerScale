<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Tests\Fixture;

use Mifrial\Messages\Chat\Exception\ChatInvalidException;
use Mifrial\Messages\Chat\Interface\Service\IChatTypeRegistry;

/**
 * In-memory реестр типов Chat с журналом вызовов регистрации.
 */
final class FakeCardTableChatRegistry implements IChatTypeRegistry
{
    /** @var array<int, string> */
    public array $calls = [];

    /** @var array<string, true> */
    public array $types = [];

    /**
     * Запоминает строку.
     *
     * @param string $type Строка.
     *
     * @return void
     */
    public function register(string $type): void
    {
        $this->calls[] = $type;
        $normalized = trim($type);
        if ($normalized === '' || $normalized === 'private' || $normalized === 'group') {
            throw new ChatInvalidException('Chat type cannot be registered');
        }

        $this->types[$normalized] = true;
    }

    /**
     * Строка зарегистрирована.
     *
     * @param string $type Строка.
     *
     * @return bool Признак.
     */
    public function isRegistered(string $type): bool
    {
        return isset($this->types[trim($type)]);
    }
}
