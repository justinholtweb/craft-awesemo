<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

/**
 * One finding on the health screen.
 *
 * Every issue carries what to do about it, not just what is wrong — a health check that reports
 * "SVG mode has no path data" and stops has told the reader nothing they can act on.
 */
class HealthIssue
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public const NOTE = 'note';

    public const OK = 'ok';

    public function __construct(
        public string $key,
        public string $level,
        public string $title,
        public string $detail = '',
        public string $fix = '',
        public ?string $actionUrl = null,
        public string $actionLabel = '',
        /** @var string[] */
        public array $items = [],
    ) {}

    public function getIsProblem(): bool
    {
        return $this->level === self::ERROR || $this->level === self::WARNING;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'level' => $this->level,
            'title' => $this->title,
            'detail' => $this->detail,
            'fix' => $this->fix,
            'actionUrl' => $this->actionUrl,
            'actionLabel' => $this->actionLabel,
            'items' => $this->items,
        ];
    }
}
