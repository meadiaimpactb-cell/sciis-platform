<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ListingCategory;
use App\Enums\ListingType;
use App\Models\Event;
use App\Models\Listing;
use App\Models\NewsPost;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Static hosting: news, event, startup and opportunity pages published after the last site build have no prerendered
 * HTML yet, so the web server sends their addresses (and their /en twins) here instead of blindly serving the SPA shell.
 * A published item gets the shell (200.html, which renders it in the browser); anything else gets the real 404 page
 * with a 404 status — no "soft 404" for search engines.
 */
class SiteShellController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Read by name: the optional `{locale}` segment would shift positional arguments.
        $slug = (string) $request->route('slug');
        $category = $request->route('category');
        $exists = match ((string) $request->route('kind')) {
            'events' => Event::query()->published()->where('audience', 'public')->where('slug', $slug)->exists(),
            // A name that is members' data (directory closed to the public, partners-only opportunity) answers 404, so the status
            // does not tell a visitor that it exists. 404.html is the same app shell, so a member still gets the page.
            'startups' => (bool) setting('directory.startups_public', true)
                && Listing::query()->published()->ofType(ListingType::Startup)->where('slug', $slug)->exists(),
            'opportunities' => Listing::query()->published()->ofType(ListingType::Opportunity)->where('audience', Listing::AUDIENCE_ALL)
                ->where('category', ListingCategory::fromSlug((string) $category)?->value)->where('slug', $slug)->exists(),
            default => NewsPost::query()->published()->where('slug', $slug)->exists(),
        };
        $file = public_path($exists ? '200.html' : '404.html');
        $html = is_file($file) ? (string) file_get_contents($file) : '';

        return response($html, $exists ? 200 : 404, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'public, max-age=0, must-revalidate',
            'X-Robots-Tag' => $exists ? 'index, follow' : 'noindex',
        ]);
    }
}
