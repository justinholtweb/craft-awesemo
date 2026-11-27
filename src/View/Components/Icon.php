<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\View\Components;

use Closure;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\View;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use JustinHoltWeb\Awesemo\View\BladeDirectives;

/**
 * `<x-awesemo-icon name="solid:user" size="lg" />`.
 *
 * Named props are render options; any other attribute (`data-*`, `id`, `class`) is passed through
 * as one, exactly as a Twig template's options are. Event-handler attributes are dropped by the
 * renderer, whoever passes them.
 */
class Icon extends Component
{
    public function __construct(
        public mixed $name = null,
        public ?string $size = null,
        public ?string $mode = null,
        public ?string $animation = null,
        public ?string $label = null,
        public ?string $title = null,
        public bool $fixedWidth = false,
    ) {}

    /**
     * Blade resolves a component's view before it hands over the attributes, so they only arrive
     * here, in the closure's `$data`. The closure returns a real view that prints the finished
     * markup — not a string, which Blade would compile as an inline template, so an attribute
     * value containing `{{ … }}` would run as code.
     */
    public function render(): Closure
    {
        return function (array $data): ViewContract {
            $options = array_filter([
                'size' => $this->size,
                'mode' => $this->mode,
                'animation' => $this->animation,
                'label' => $this->label,
                'title' => $this->title,
                'fixedWidth' => $this->fixedWidth ?: null,
            ], static fn ($value) => $value !== null && $value !== '');

            $attributes = $data['attributes'] ?? null;

            if ($attributes instanceof ComponentAttributeBag) {
                foreach ($attributes->getAttributes() as $attribute => $value) {
                    $options[$attribute] = $value;
                }
            }

            return View::file(dirname(__DIR__, 3).'/resources/blade/icon.blade.php', [
                'html' => BladeDirectives::icon($this->name, $options),
            ]);
        };
    }
}
