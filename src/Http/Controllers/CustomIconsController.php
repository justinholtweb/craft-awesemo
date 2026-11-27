<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\ViewErrorBag;
use JustinHoltWeb\Awesemo\Http\Controllers\Concerns\RendersScreens;
use JustinHoltWeb\Awesemo\Models\CustomIcon;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\t;

/**
 * The site's own SVGs, used exactly like Font Awesome's.
 *
 * The routes already require *Manage the catalogue*; every action here also 404s while custom
 * icons are switched off in settings, as Awesemo 5 did.
 */
class CustomIconsController
{
    use RendersScreens;
    use RespondsWithFlash;

    /** The largest SVG accepted, upload or paste. An icon is a few KB; this is generous. */
    public const int MAX_SVG_BYTES = 512000;

    public function index(): CpScreenResponse
    {
        $this->requireEnabled();
        $plugin = Plugin::getInstance();
        $rows = [];

        foreach ($plugin->customIcons->all() as $icon) {
            $rows[] = [
                'icon' => $icon,
                'html' => $this->preview($icon),
            ];
        }

        return new CpScreenResponse()
            ->title(t('Custom icons', category: 'awesemo'))
            ->selectedSubnavItem('custom')
            ->contentTemplate('awesemo/custom/_index', [
                'rows' => $rows,
                'cssUrls' => $this->screenCss(),
            ]);
    }

    public function edit(Request $request, ?int $iconId = null): CpScreenResponse
    {
        $this->requireEnabled();
        $plugin = Plugin::getInstance();
        $icon = $iconId !== null ? $plugin->customIcons->findById($iconId) : new CustomIcon;

        if ($icon === null) {
            abort(404, t('No such icon.', category: 'awesemo'));
        }

        $isNew = $icon->id === null;
        $errors = $request->session()->get('errors');
        $errors = $errors instanceof ViewErrorBag ? $errors->getBag('default')->getMessages() : [];

        return new CpScreenResponse()
            ->title($isNew ? t('New custom icon', category: 'awesemo') : $icon->getLabel())
            ->selectedSubnavItem('custom')
            ->crumbs([['label' => t('Custom icons', category: 'awesemo'), 'url' => cp_url('awesemo/custom')]])
            ->contentTemplate('awesemo/custom/_edit', [
                'icon' => $icon,
                'isNew' => $isNew,
                'old' => [
                    'name' => $request->old('name', $icon->name),
                    'label' => $request->old('label', $icon->label),
                    'keywords' => $request->old('keywords', implode(', ', $icon->keywords)),
                    'svg' => $request->old('svg', ''),
                ],
                'errors' => $errors,
                'preview' => $isNew ? '' : $this->preview($icon),
                'maxKb' => (int) (self::MAX_SVG_BYTES / 1024),
                'cssUrls' => $this->screenCss(),
            ]);
    }

    public function save(Request $request): Response
    {
        $this->requireEnabled();
        $service = Plugin::getInstance()->customIcons;
        $iconId = (int) $request->input('iconId', 0);
        $icon = $iconId > 0 ? $service->findById($iconId) : new CustomIcon;

        if ($icon === null) {
            abort(404, t('No such icon.', category: 'awesemo'));
        }

        $icon->setName((string) $request->input('name', $icon->name));
        $icon->label = (string) $request->input('label', $icon->label);
        $icon->setKeywords((string) $request->input('keywords', implode(', ', $icon->keywords)));

        // Either half of the form is enough: a file, or markup pasted into the textarea. Editing
        // a name without touching either keeps the artwork that is already there.
        $svg = (string) $request->input('svg', '');
        $upload = $request->file('file');

        if ($upload instanceof UploadedFile) {
            if (! $upload->isValid() || $upload->getSize() > self::MAX_SVG_BYTES) {
                return $this->failure($request, ['body' => [t('Upload an SVG under {size} KB.', ['size' => (int) (self::MAX_SVG_BYTES / 1024)], category: 'awesemo')]]);
            }

            $svg = (string) $upload->get();

            if ($icon->name === '') {
                // A file called `acme-logo.svg` has already said what it wants to be called.
                $icon->setName(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME));
            }
        }

        if (strlen($svg) > self::MAX_SVG_BYTES) {
            return $this->failure($request, ['body' => [t('Upload an SVG under {size} KB.', ['size' => (int) (self::MAX_SVG_BYTES / 1024)], category: 'awesemo')]]);
        }

        if (trim($svg) !== '') {
            try {
                $parsed = $service->parseSvg($svg);
            } catch (Throwable $e) {
                return $this->failure($request, ['body' => [$e->getMessage()]]);
            }

            $icon->width = (int) $parsed['width'];
            $icon->height = (int) $parsed['height'];
            $icon->body = (string) $parsed['body'];
        } elseif ($icon->id === null) {
            return $this->failure($request, ['body' => [t('Upload or paste an SVG.', category: 'awesemo')]]);
        }

        if (! $service->save($icon)) {
            return $this->failure($request, $icon->getErrors());
        }

        return $this->asSuccess(t('Icon saved.', category: 'awesemo'), ['icon' => $icon->forJson()], cp_url('awesemo/custom'));
    }

    public function destroy(int $iconId): Response
    {
        $this->requireEnabled();

        if (! Plugin::getInstance()->customIcons->delete($iconId)) {
            return $this->asFailure(t('No such icon.', category: 'awesemo'));
        }

        return $this->asSuccess(t('Icon deleted.', category: 'awesemo'), redirect: cp_url('awesemo/custom'));
    }

    private function requireEnabled(): void
    {
        if (! Plugin::getInstance()->getSettings()->allowCustomIcons) {
            abort(404, 'Custom icons are switched off.');
        }
    }

    /**
     * Back to the form with the errors and what was typed — never the uploaded file, which a
     * browser won't let a page refill anyway.
     *
     * @param  array<string, list<string>|string>  $errors
     */
    private function failure(Request $request, array $errors): Response
    {
        if ($request->expectsJson()) {
            return $this->asJsonFailure(t('Could not save that icon.', category: 'awesemo'), ['errors' => $errors]);
        }

        /** @var RedirectResponse */
        return back()
            ->withErrors($errors)
            ->withInput($request->except(['file']))
            ->with('error', t('Could not save that icon.', category: 'awesemo'));
    }

    private function preview(CustomIcon $icon): string
    {
        try {
            return (string) Plugin::getInstance()->renderer->html($icon->toIcon(), ['mode' => 'svg']);
        } catch (Throwable) {
            return '';
        }
    }
}
