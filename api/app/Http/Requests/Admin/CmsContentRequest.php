<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;
use App\Models\NewsPost;
use App\Rules\PageSections;
use App\Support\PhotoFrames;

/** CMS-02 — slug is optional on create (auto-generated server-side, #32). */
class CmsContentRequest extends ApiRequest
{
    /** Site-menu links: an internal path (no protocol-relative //), an https:// address or a mailto: link. */
    private const NAV_LINK = '/^(\/(?!\/)[^\s<>"]*|https:\/\/[^\s<>"]+|mailto:[^\s<>"]+)$/';

    private const HEX_COLOR = 'regex:/^#[0-9A-Fa-f]{6}$/D';

    /** Name of a section or an item of the admin panel's menu: `operations`, `content-news`. */
    private const MENU_KEY = 'regex:/^[a-z][a-z0-9-]*$/D';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isCreate = $this->isMethod('POST');
        $req = $isCreate ? 'required' : 'sometimes';

        return [
            'slug' => ['sometimes', 'nullable', 'string', 'max:160', 'regex:/^[a-z0-9\-]+$/'],
            'title_ar' => [$req, 'string', 'max:190'],
            'title_en' => ['nullable', 'string', 'max:190'],
            'body_ar' => ['nullable', 'string'],
            'body_en' => ['nullable', 'string'],
            'version' => ['nullable', 'string', 'max:20'],
            'is_published' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'category' => ['nullable', 'string', 'max:60'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'registration_url' => ['nullable', 'url', 'max:255'],
            // news authors (E-E-A-T)
            'author_name' => ['nullable', 'string', 'max:120'],
            'author_title' => ['nullable', 'string', 'max:160'],
            'author_bio' => ['nullable', 'string', 'max:2000'],
            'author_avatar_url' => ['nullable', 'string', 'max:500'],
            'author_linkedin_url' => ['nullable', 'url', 'max:500'],
            // media centre (news / events): summary, category, pinned article, place and map link of an event
            'summary_ar' => ['nullable', 'string', 'max:400'],
            'summary_en' => ['nullable', 'string', 'max:400'],
            'category_ar' => ['nullable', 'string', 'max:120'],
            'category_en' => ['nullable', 'string', 'max:120'],
            'is_pinned' => ['nullable', 'boolean'],
            'location_en' => ['nullable', 'string', 'max:255'],
            'location_url' => ['nullable', 'url:http,https', 'max:500'],
            'meta.gallery' => ['nullable', 'array', 'max:20'],
            'meta.gallery.*.url' => ['required', 'string', 'max:500'],
            'meta.gallery.*.path' => ['nullable', 'string', 'max:500'],
            'meta.gallery.*.alt_ar' => ['nullable', 'string', 'max:190'],
            'meta.gallery.*.alt_en' => ['nullable', 'string', 'max:190'],
            'meta.gallery.*.width' => ['nullable', 'integer', 'min:1'],
            'meta.gallery.*.height' => ['nullable', 'integer', 'min:1'],
            'meta.display' => ['nullable', 'array:'.implode(',', array_keys(NewsPost::DISPLAY))],
            'meta.display.*' => ['boolean'],
            // growth types: stories / partners / resources (unused keys are dropped per type by the controller)
            'link_url' => ['nullable', 'url:http,https', 'max:500'],
            'sector_ar' => ['nullable', 'string', 'max:120'],
            'sector_en' => ['nullable', 'string', 'max:120'],
            'beneficiaries' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'impact_metric_ar' => ['nullable', 'string', 'max:190'],
            'impact_metric_en' => ['nullable', 'string', 'max:190'],
            'approved_for_display' => ['nullable', 'boolean'],
            // resources: investor | entrepreneur | all; events: public | members | partners (checked per type by the controller)
            'audience' => ['nullable', 'string', 'in:investor,entrepreneur,all,public,members,partners'],
            // news / events: the startup or opportunity the item is about
            'listing_id' => ['nullable', 'uuid', 'exists:listings,uuid'],
            'meta.logo' => ['nullable', 'array'],
            'meta.logo.url' => ['required_with:meta.logo', 'string', 'max:500'],
            'meta.logo.path' => ['nullable', 'string', 'max:500'],
            'meta.logo.alt_ar' => ['nullable', 'string', 'max:190'],
            'meta.logo.alt_en' => ['nullable', 'string', 'max:190'],
            'meta.logo.width' => ['nullable', 'integer', 'min:1'],
            'meta.logo.height' => ['nullable', 'integer', 'min:1'],
            'meta.file' => ['nullable', 'array'],
            'meta.file.url' => ['required_with:meta.file', 'string', 'max:500'],
            'meta.file.path' => ['nullable', 'string', 'max:500'],
            'meta.file.name' => ['nullable', 'string', 'max:190'],
            'meta.file.size' => ['nullable', 'integer', 'min:0'],
            'meta.file.mime' => ['nullable', 'string', 'max:120'],
            // meta: free-form, with typed sub-keys for the home hero (BRD-03) and cover images
            'meta' => ['nullable', 'array'],
            'meta.hero_images' => ['nullable', 'array', 'max:3'],
            'meta.hero_images.*.url' => ['required', 'string', 'max:500'],
            'meta.hero_images.*.path' => ['nullable', 'string', 'max:500'],
            'meta.hero_images.*.alt_ar' => ['nullable', 'string', 'max:190'],
            'meta.hero_images.*.alt_en' => ['nullable', 'string', 'max:190'],
            'meta.hero_images.*.width' => ['nullable', 'integer', 'min:1'],
            'meta.hero_images.*.height' => ['nullable', 'integer', 'min:1'],
            'meta.cover' => ['nullable', 'array'],
            'meta.cover.url' => ['required_with:meta.cover', 'string', 'max:500'],
            'meta.cover.path' => ['nullable', 'string', 'max:500'],
            'meta.cover.alt_ar' => ['nullable', 'string', 'max:190'],
            'meta.cover.alt_en' => ['nullable', 'string', 'max:190'],
            'meta.cover.width' => ['nullable', 'integer', 'min:1'],
            'meta.cover.height' => ['nullable', 'integer', 'min:1'],
            // public-page marketing copy: { key: { ar, en } } (strings ≤ 2000 chars, lists ≤ 20 items)
            'meta.sections' => ['nullable', new PageSections],
            // site menus on the `navigation` page (web utils/siteNavigation.ts): header links and footer link groups
            'meta.nav' => ['nullable', 'array'],
            'meta.nav.header' => ['nullable', 'array', 'max:8'],
            'meta.nav.header.*.key' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'meta.nav.header.*.label_ar' => ['required', 'string', 'max:80'],
            'meta.nav.header.*.label_en' => ['nullable', 'string', 'max:80'],
            'meta.nav.header.*.to' => ['required', 'string', 'max:300', 'regex:'.self::NAV_LINK],
            'meta.nav.header.*.visible' => ['sometimes', 'boolean'],
            'meta.nav.header.*.children' => ['nullable', 'array', 'max:10'],
            'meta.nav.header.*.children.*.key' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'meta.nav.header.*.children.*.label_ar' => ['required', 'string', 'max:80'],
            'meta.nav.header.*.children.*.label_en' => ['nullable', 'string', 'max:80'],
            'meta.nav.header.*.children.*.to' => ['required', 'string', 'max:300', 'regex:'.self::NAV_LINK],
            'meta.nav.header.*.children.*.visible' => ['sometimes', 'boolean'],
            'meta.nav.footer' => ['nullable', 'array', 'max:6'],
            'meta.nav.footer.*.key' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'meta.nav.footer.*.title_ar' => ['required', 'string', 'max:80'],
            'meta.nav.footer.*.title_en' => ['nullable', 'string', 'max:80'],
            'meta.nav.footer.*.visible' => ['sometimes', 'boolean'],
            'meta.nav.footer.*.links' => ['required', 'array', 'min:1', 'max:10'],
            'meta.nav.footer.*.links.*.key' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'meta.nav.footer.*.links.*.label_ar' => ['required', 'string', 'max:80'],
            'meta.nav.footer.*.links.*.label_en' => ['nullable', 'string', 'max:80'],
            'meta.nav.footer.*.links.*.to' => ['required', 'string', 'max:300', 'regex:'.self::NAV_LINK],
            'meta.nav.footer.*.links.*.visible' => ['sometimes', 'boolean'],
            // buttons of the public site switched off on the `site-buttons` page (web utils/siteButtons.ts)
            'meta.buttons' => ['nullable', 'array:hidden'],
            'meta.buttons.hidden' => ['present_with:meta.buttons', 'array', 'max:400'],
            'meta.buttons.hidden.*' => ['string', 'max:80', 'regex:/^[a-z0-9_-]+\.[a-z0-9_]+$/', 'distinct'],
            // look of the join window on the `join-window` page (web utils/joinWindow.ts); an empty colour follows the site's own
            'meta.window' => ['nullable', 'array:colors,cards,intro'],
            'meta.window.colors' => ['nullable', 'array:header,body,card,footer,accent'],
            'meta.window.colors.*' => ['nullable', 'string', self::HEX_COLOR],
            'meta.window.cards' => ['nullable', 'array', 'max:3'],
            'meta.window.cards.*' => ['array:key,icon,color'],
            'meta.window.cards.*.key' => ['required', 'string', 'in:investor,startup,owner', 'distinct'],
            'meta.window.cards.*.icon' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z-]*$/'],
            'meta.window.cards.*.color' => ['nullable', 'string', self::HEX_COLOR],
            'meta.window.intro' => ['nullable', 'boolean'],
            // the frame round the site's photographs on the `photo-frames` page (App\Support\PhotoFrames)
            'meta.frame' => ['nullable', 'array:style,cards,motion'],
            'meta.frame.style' => ['required_with:meta.frame', 'string', 'in:'.implode(',', PhotoFrames::STYLES)],
            'meta.frame.cards' => ['nullable', 'boolean'],
            'meta.frame.motion' => ['nullable', 'boolean'],
            // side menu of the admin panel on the `admin-menu` page (web utils/adminMenu.ts): its sections in order, then
            // its items in order, each with the section it sits in; a name left empty is the panel's own
            'meta.menu' => ['nullable', 'array:groups,items'],
            'meta.menu.groups' => ['nullable', 'array', 'max:12'],
            'meta.menu.groups.*' => ['array:key,title_ar,title_en'],
            'meta.menu.groups.*.key' => ['required', 'string', 'max:40', self::MENU_KEY, 'distinct'],
            'meta.menu.groups.*.title_ar' => ['nullable', 'string', 'max:60'],
            'meta.menu.groups.*.title_en' => ['nullable', 'string', 'max:60'],
            'meta.menu.items' => ['nullable', 'array', 'max:80'],
            'meta.menu.items.*' => ['array:key,group,hidden,label_ar,label_en'],
            'meta.menu.items.*.key' => ['required', 'string', 'max:60', self::MENU_KEY, 'distinct'],
            'meta.menu.items.*.group' => ['required', 'string', 'max:40', self::MENU_KEY],
            'meta.menu.items.*.hidden' => ['nullable', 'boolean'],
            'meta.menu.items.*.label_ar' => ['nullable', 'string', 'max:60'],
            'meta.menu.items.*.label_en' => ['nullable', 'string', 'max:60'],
            // text overrides on the `ui-texts` page (web utils/uiTexts.ts): any text of the platform, Arabic and/or English
            'meta.texts' => ['nullable', 'array', 'max:4000'],
            'meta.texts.*.key' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', 'distinct'],
            'meta.texts.*.ar' => ['nullable', 'string', 'max:5000'],
            'meta.texts.*.en' => ['nullable', 'string', 'max:5000'],
            'meta.texts.*.plural' => ['sometimes', 'boolean'],
            // the languages in which the council emptied the text: it shows nothing there (an empty string arrives as null)
            'meta.texts.*.off' => ['sometimes', 'array', 'max:2'],
            'meta.texts.*.off.*' => ['string', 'in:ar,en', 'distinct'],
        ];
    }

    /**
     * Laravel rebuilds wildcard-validated lists rule by rule, which moves menu links without a `key` to the end. The
     * site menus are taken from the submitted (already validated) input instead, in their order, with only the known
     * fields. The cards of the join window and the admin panel's menu are put back in the order they came in.
     *
     * @param  array-key|null  $key
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $nav = $this->input('meta.nav');
        if (is_array($nav) && isset($data['meta']) && is_array($data['meta']) && array_key_exists('nav', $data['meta'])) {
            $data['meta']['nav'] = $this->cleanNav($nav);
        }
        if (is_array($data['meta']['window']['cards'] ?? null)) {
            ksort($data['meta']['window']['cards']);
        }
        foreach (['groups', 'items'] as $list) {
            if (is_array($data['meta']['menu'][$list] ?? null)) {
                ksort($data['meta']['menu'][$list]);
            }
        }

        return data_get($data, $key, $default);
    }

    /**
     * @param  array<string, mixed>  $nav
     * @return array<string, mixed>
     */
    private function cleanNav(array $nav): array
    {
        $link = static fn (array $l): array => array_filter([
            'key' => $l['key'] ?? null,
            'label_ar' => (string) $l['label_ar'],
            'label_en' => $l['label_en'] ?? null,
            'to' => (string) $l['to'],
            'visible' => (bool) ($l['visible'] ?? true),
        ], static fn (mixed $v, string $k): bool => $k !== 'key' || $v !== null, ARRAY_FILTER_USE_BOTH);

        $out = [];
        if (is_array($nav['header'] ?? null)) {
            $out['header'] = array_values(array_map(static fn (array $l): array => $link($l) + (empty($l['children']) || ! is_array($l['children'])
                ? [] : ['children' => array_values(array_map($link, $l['children']))]), $nav['header']));
        }
        if (is_array($nav['footer'] ?? null)) {
            $out['footer'] = array_values(array_map(static fn (array $g): array => array_filter([
                'key' => $g['key'] ?? null,
                'title_ar' => (string) $g['title_ar'],
                'title_en' => $g['title_en'] ?? null,
                'visible' => (bool) ($g['visible'] ?? true),
                'links' => array_values(array_map($link, (array) $g['links'])),
            ], static fn (mixed $v, string $k): bool => $k !== 'key' || $v !== null, ARRAY_FILTER_USE_BOTH), $nav['footer']));
        }

        return $out;
    }
}
