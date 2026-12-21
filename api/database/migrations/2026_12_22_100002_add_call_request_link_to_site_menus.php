<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Footer → «فرص الأثر»: adds the link to «اطلب اتصالًا» to a stored menu that still has the built-in group, once and at
 * its end. Everything the council edited there stays as it is; its name comes from the site's texts.
 */
return new class extends Migration
{
    private const LINK = ['key' => 'requestCall', 'to' => '/request-call'];

    public function up(): void
    {
        $this->each(fn (array $links): array => count($links) < 10 && ! in_array(self::LINK['to'], array_column($links, 'to'), true) ? [...$links, self::LINK] : $links);
    }

    public function down(): void
    {
        $this->each(fn (array $links): array => array_values(array_filter($links, fn (array $l): bool => ($l['key'] ?? null) !== self::LINK['key'])));
    }

    /** @param callable(list<array<string, mixed>>): list<array<string, mixed>> $change */
    private function each(callable $change): void
    {
        $page = Page::query()->where('slug', 'navigation')->first();
        $meta = is_array($page?->meta) ? $page->meta : [];
        foreach ($meta['nav']['footer'] ?? [] as $i => $group) {
            if (($group['key'] ?? null) === 'g_opportunities') {
                $meta['nav']['footer'][$i]['links'] = $change($group['links'] ?? []);
            }
        }
        if ($page !== null && $meta !== $page->meta) {
            $page->forceFill(['meta' => $meta])->save();
        }
    }
};
