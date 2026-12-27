<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

final readonly class IncomingParticipant
{
    public function __construct(
        public ?string $name,
        public ?string $username,
        public ?string $avatarUrl,
    ) {}

    /** @return array{name: string|null, username: string|null, avatar_url: string|null} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'username' => $this->username,
            'avatar_url' => $this->avatarUrl,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            name: data_get($data, 'name'),
            username: data_get($data, 'username'),
            avatarUrl: data_get($data, 'avatar_url'),
        );
    }
}
