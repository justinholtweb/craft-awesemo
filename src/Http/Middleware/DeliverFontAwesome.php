<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Put Font Awesome on the site's pages, and take everybody else's off them.
 *
 * Pushed onto the `craft.web` group, so it runs for site requests only. Before the page renders,
 * the stylesheet (or kit) is registered with Craft's HtmlStack, which the template's `head()`
 * prints; after, other copies of Font Awesome are stripped from an HTML response — the reason
 * this plugin exists in WordPress form. Neither step is ever worth a broken page.
 */
class DeliverFontAwesome
{
    public function handle(Request $request, Closure $next): Response
    {
        $plugin = Plugin::getInstance();

        try {
            if ($plugin->delivery->getShouldAutoRegister()) {
                $plugin->delivery->register();
            }
        } catch (Throwable $e) {
            Log::warning(Plugin::LOG_PREFIX.'Could not register Font Awesome: '.$e->getMessage());
        }

        $response = $next($request);

        if (! $plugin->getSettings()->dedupe || ! $this->isHtml($response)) {
            return $response;
        }

        try {
            if ($plugin->sources->getSource()->getIsDelivering()) {
                $content = (string) $response->getContent();

                if ($content !== '') {
                    $response->setContent($plugin->delivery->dedupe($content));
                }
            }
        } catch (Throwable $e) {
            Log::warning(Plugin::LOG_PREFIX.'Could not remove duplicate Font Awesome: '.$e->getMessage());
        }

        return $response;
    }

    private function isHtml(Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        $type = strtolower((string) ($response->headers->get('Content-Type') ?? 'text/html'));

        return str_contains($type, 'html') && is_string($response->getContent());
    }
}
