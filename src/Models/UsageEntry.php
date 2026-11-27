<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

/**
 * One place an icon is referenced. A template file, or an element's content.
 */
class UsageEntry
{
    public function __construct(
        /** `template` or `content`. */
        public string $type = 'template',
        /** A template path, or an element id. */
        public string $location = '',
        public string $label = '',
        public ?string $url = null,
        public int $count = 1,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'location' => $this->location,
            'label' => $this->label,
            'url' => $this->url,
            'count' => $this->count,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            type: (string) ($data['type'] ?? 'template'),
            location: (string) ($data['location'] ?? ''),
            label: (string) ($data['label'] ?? ''),
            url: $data['url'] ?? null,
            count: (int) ($data['count'] ?? 1),
        );
    }
}
