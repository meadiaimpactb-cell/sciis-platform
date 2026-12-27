<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Event;
use App\Models\Faq;
use App\Models\KnowledgeResource;
use App\Models\Listing;
use App\Models\NewsPost;
use App\Models\Partner;
use App\Models\Story;
use App\Services\MediaPublishers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Pages / FAQs / news / events (CMS-02) + impact stories / partners / knowledge resources. */
class CmsContentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isStaff = $request->user()?->isStaff() ?? false;

        $data = [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title(),
            'body' => $this->body(),
            'version' => $this->version,
            'is_published' => $this->is_published,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'sort' => $this->sort,
            'meta' => $this->meta,
        ];

        if ($isStaff) {
            $data += ['title_ar' => $this->title_ar, 'title_en' => $this->title_en, 'body_ar' => $this->body_ar, 'body_en' => $this->body_en];
        }
        if ($this->resource instanceof NewsPost || $this->resource instanceof Event) {
            // The startup or opportunity this item is about (its profile lists it under «الأخبار والإعلام»).
            $listing = $this->listing_id !== null ? Listing::query()->find($this->listing_id) : null;
            $data['listing'] = $listing !== null && ($isStaff || $listing->isPublished()) ? ['id' => $listing->uuid, 'name' => $listing->displayName(), 'path' => $listing->path()] : null;
            $data = $this->mediaPost($request, $data, $isStaff);
            if ($isStaff && $this->resource instanceof Event) {
                $data['audience'] = $this->audience;
            }
        }
        if ($this->resource instanceof Faq) {
            // FAQ clients (web PublicFaq / mobile) consume question/answer/category.
            $data += ['question' => $this->title(), 'answer' => $this->body(), 'category' => $this->category];
        }
        if ($this->resource instanceof Story) {
            $data += [
                'sector' => $this->resource->localized('sector'),
                'beneficiaries' => $this->beneficiaries,
                'impact_metric' => $this->resource->localized('impact_metric'),
                'link_url' => $this->link_url,
            ];
            if ($isStaff) {
                $data += ['sector_ar' => $this->sector_ar, 'sector_en' => $this->sector_en, 'impact_metric_ar' => $this->impact_metric_ar, 'impact_metric_en' => $this->impact_metric_en];
            }
        }
        if ($this->resource instanceof Partner) {
            $data += ['name' => $this->title(), 'link_url' => $this->link_url];
            if ($isStaff) {
                $data['approved_for_display'] = $this->approved_for_display;
            }
        }
        if ($this->resource instanceof KnowledgeResource) {
            $file = is_array($this->meta) ? ($this->meta['file'] ?? null) : null;
            $data += [
                'audience' => $this->audience,
                'link_url' => $this->link_url,
                'url' => $this->resource->url(),
                'file' => is_array($file) ? ['name' => $file['name'] ?? null, 'size' => $file['size'] ?? null, 'mime' => $file['mime'] ?? null] : null,
            ];
        }

        return $data;
    }

    /**
     * News and events (media centre). The admin screens get everything; everywhere else, a part the council hid
     * (`meta.display`) is left out of the answer itself, so it never reaches a visitor's browser.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mediaPost(Request $request, array $data, bool $isStaff): array
    {
        /** @var NewsPost|Event $post */
        $post = $this->resource;
        $all = $isStaff && $request->is('api/v1/admin/*');
        $show = $post->display();
        $sees = fn (string $part): bool => $all || $show[$part];

        // `kind` says which address the item has; to the visitor both are articles of the media centre.
        $data['kind'] = $post instanceof Event ? 'events' : 'news';
        $data['is_pinned'] = (bool) $post->is_pinned;
        $data['display'] = $show;
        $data['summary'] = $sees('summary') ? $post->localized('summary') : null;
        $data['category'] = $sees('category') ? $post->localized('category') : null;
        $data['author'] = $sees('author') ? $post->author() : null;
        // the company it belongs to in the media centre (MediaPublishers); a hidden author is not given away here
        $publishers = app(MediaPublishers::class);
        $data['publisher'] = $publishers->keyOf($sees('author') ? $post->author_name : null);
        if (! $all) {
            if ($data['author'] !== null) {
                $data['author']['name'] = $publishers->nameOf($data['author']['name']);
            }
            $data['meta'] = array_diff_key((array) $post->meta, ['display' => 1] + ($show['cover'] ? [] : ['cover' => 1]) + ($show['gallery'] ? [] : ['gallery' => 1]));
        }

        if ($post instanceof Event) {
            $data += [
                'starts_at' => $sees('date') ? $post->starts_at?->toIso8601String() : null,
                'ends_at' => $sees('date') ? $post->ends_at?->toIso8601String() : null,
                'is_past' => $post->isPast(),
                'location' => $sees('location') ? ($all ? $post->location : $post->place()) : null,
                'location_url' => $sees('location') ? $post->location_url : null,
                'registration_url' => $sees('registration') ? $post->registration_url : null,
                // MTG-04 — the static page lazy-loads the registration form only when this is on (live status fetched client-side).
                'registration_enabled' => $sees('registration') && (bool) $post->registration_enabled,
            ];
        }
        if (! $sees('date')) {
            $data['published_at'] = $data['updated_at'] = null;
        }

        if ($all) {
            // Raw columns for the admin form.
            $data += $post->only([
                'summary_ar', 'summary_en', 'category_ar', 'category_en',
                'author_name', 'author_title', 'author_bio', 'author_avatar_url', 'author_linkedin_url',
            ]);
            if ($post instanceof Event) {
                $data['location_en'] = $post->location_en;
                $data['registrations_count'] = $post->registrations()->count();
            }
        }

        return $data;
    }
}
