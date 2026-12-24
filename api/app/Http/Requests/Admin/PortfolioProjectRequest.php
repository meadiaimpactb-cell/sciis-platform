<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

/** «مشاريعنا» — one project of the showcase (admin → content → «مشاريعنا»). Only the Arabic name is required. */
class PortfolioProjectRequest extends ApiRequest
{
    /** An image of the site (/images/…) or one from the media store (an absolute address). */
    private const IMAGE = '/^(\/(?!\/)|https?:\/\/)[^\s<>"]+$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'slug' => ['sometimes', 'nullable', 'string', 'max:160', 'regex:/^[a-z0-9\-]+$/'],
            'name_ar' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:190'],
            'summary_ar' => ['sometimes', 'nullable', 'string', 'max:300'],
            'summary_en' => ['sometimes', 'nullable', 'string', 'max:300'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sector_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sector_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            // visitors are sent there: a secure address only
            'url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https'],
            'brand_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_visible' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_soon' => ['sometimes', 'boolean'],
        ];
        foreach (['logo', 'cover'] as $image) {
            $rules += [
                $image => ['sometimes', 'nullable', 'array'],
                "{$image}.url" => ["required_with:{$image}", 'string', 'max:500', 'regex:'.self::IMAGE],
                "{$image}.path" => ['nullable', 'string', 'max:500'],
                "{$image}.width" => ['nullable', 'integer', 'min:1', 'max:20000'],
                "{$image}.height" => ['nullable', 'integer', 'min:1', 'max:20000'],
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('validation.attributes') + [
            'name_ar' => __('messages.portfolio.fields.name_ar'),
            'name_en' => __('messages.portfolio.fields.name_en'),
            'summary_ar' => __('messages.portfolio.fields.summary'),
            'summary_en' => __('messages.portfolio.fields.summary'),
            'description_ar' => __('messages.portfolio.fields.description'),
            'description_en' => __('messages.portfolio.fields.description'),
            'sector_ar' => __('messages.portfolio.fields.sector'),
            'sector_en' => __('messages.portfolio.fields.sector'),
            'url' => __('messages.portfolio.fields.url'),
            'brand_color' => __('messages.portfolio.fields.brand_color'),
            'logo.url' => __('messages.portfolio.fields.logo'),
            'cover.url' => __('messages.portfolio.fields.cover'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['url.url' => __('messages.portfolio.url_https')];
    }
}
