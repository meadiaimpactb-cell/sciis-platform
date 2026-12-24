<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ContactCategory;
use App\Enums\OpportunityStatus;
use App\Enums\UserType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** ADM-03 */
class UpdateSettingsRequest extends ApiRequest
{
    /** A phone as people write it: an optional +, then digits and spaces. */
    private const PHONE = 'regex:/^\+?[0-9][0-9 ]{6,18}$/';

    /**
     * The settings screen shows one message under the field that failed, so the message names "this setting"
     * instead of the technical key (`settings.sla.review_days`).
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $label = (string) __('messages.settings.attribute');
        $names = [];
        foreach (array_keys($this->rules()) as $rule) {
            $names[str_replace('\.', '.', $rule)] = $label;
        }

        return $names + parent::attributes();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $staff = Rule::exists('users', 'id')->where('type', UserType::Staff->value);
        $routing = [];
        foreach (ContactCategory::cases() as $category) {
            $routing['settings.contact\.routing\.'.$category->value] = ['sometimes', 'nullable', 'integer', $staff];
        }

        return $routing + [
            'settings' => ['required', 'array', 'min:1'],
            'settings.*' => ['nullable'],
            'settings.opportunity\.access_policy' => ['sometimes', 'string', 'in:nomination_only,browse_all,both'],
            'settings.opportunity\.funding_display' => ['sometimes', 'string', 'in:band,exact,hidden'],
            'settings.opportunity\.max_nominations_per_opportunity' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'settings.sla\.review_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'settings.sla\.completion_days' => ['sometimes', 'integer', 'min:1', 'max:180'],
            'settings.sla\.evaluation_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'settings.sla\.owner_decision_days' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'settings.sla\.matching_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.sla\.connection_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.sla\.negotiation_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.sla\.completion_reminder_days' => ['sometimes', 'array', 'max:5'],
            'settings.sla\.completion_reminder_days.*' => ['integer', 'min:0', 'max:60'],
            'settings.sla\.completion_auto_close_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'settings.evaluation\.score_diff_threshold' => ['sometimes', 'integer', 'min:1', 'max:4'],
            // PRJ-02 / PRJ-03 / ENT-10 — follow-up & impact
            'settings.follow_up\.report_frequency' => ['sometimes', 'string', 'in:monthly,quarterly,semiannual,annual'],
            'settings.follow_up\.report_grace_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'settings.follow_up\.report_reminder_days' => ['sometimes', 'array', 'max:5'],
            'settings.follow_up\.report_reminder_days.*' => ['integer', 'min:0', 'max:60'],
            'settings.follow_up\.report_overdue_reminder_days' => ['sometimes', 'array', 'max:5'],
            'settings.follow_up\.report_overdue_reminder_days.*' => ['integer', 'min:1', 'max:180'],
            'settings.follow_up\.stalled_after_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.follow_up\.updates_require_review' => ['sometimes', 'boolean'],
            'settings.documents\.max_size_mb' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'settings.documents\.allowed_mimes' => ['sometimes', 'array', 'min:1', 'max:20'],
            'settings.documents\.allowed_mimes.*' => ['string', 'max:150', 'regex:/^[a-z0-9.+-]+\/[a-z0-9.+-]+$/'],
            'settings.privacy\.retention_days\.rejected' => ['sometimes', 'integer', 'min:30', 'max:3650'],
            'settings.privacy\.retention_days\.withdrawn' => ['sometimes', 'integer', 'min:30', 'max:3650'],
            'settings.privacy\.retention_days\.inactive' => ['sometimes', 'integer', 'min:30', 'max:3650'],
            'settings.membership\.fee_sar' => ['sometimes', 'numeric', 'min:0', 'max:10000000'],
            // the platform's own name and official channels
            'settings.platform\.name_ar' => ['sometimes', 'string', 'min:2', 'max:190'],
            'settings.platform\.name_en' => ['sometimes', 'string', 'min:2', 'max:190'],
            'settings.platform\.short_name' => ['sometimes', 'string', 'min:2', 'max:20'],
            'settings.platform\.official_email' => ['sometimes', 'email', 'max:190'],
            'settings.platform\.official_phone' => ['sometimes', 'nullable', 'string', self::PHONE],
            'settings.platform\.whatsapp' => ['sometimes', 'nullable', 'string', self::PHONE],
            'settings.platform\.email_investors' => ['sometimes', 'nullable', 'email', 'max:190'],
            'settings.platform\.email_entrepreneurs' => ['sometimes', 'nullable', 'email', 'max:190'],
            'settings.platform\.social\.x' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'settings.platform\.social\.linkedin' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'settings.platform\.social\.instagram' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'settings.platform\.social\.youtube' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'settings.membership\.requires_prior_investments' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.security\.idle_timeout_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            // MAT-06 / OPP-07 / INV-07 / MSG-03
            'settings.matching\.weight_sector' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.weight_stage' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.weight_region' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.weight_type' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.weight_range' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.weight_impact' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.matching\.decline_penalty' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'settings.matching\.engagement_bonus' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'settings.matching\.alert_min_score' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'settings.investor\.profile_reminder_days' => ['sometimes', 'integer', 'min:0', 'max:730'],
            'settings.notifications\.weekly_digest' => ['sometimes', 'boolean'],
            // a text message sender id: Latin letters and digits, 11 at most
            'settings.notifications\.sms_sender' => ['sometimes', 'string', 'regex:/^[A-Za-z0-9 ]{1,11}$/'],
            'settings.public\.featured_public' => ['sometimes', 'boolean'],
            'settings.legal\.terms_version' => ['sometimes', 'string', 'max:20'],
            'settings.legal\.privacy_policy_version' => ['sometimes', 'string', 'max:20'],
            'settings.legal\.nda_version' => ['sometimes', 'string', 'max:20'],
            'settings.analytics\.ga4_measurement_id' => ['sometimes', 'nullable', 'string', 'regex:/^G-[A-Z0-9]{4,16}$/'],
            // ADM-09 automatic reviewer assignment / RPT-04..06 export cap
            'settings.assignment\.auto_assign_reviewer' => ['sometimes', 'boolean'],
            'settings.assignment\.reviewer_strategy' => ['sometimes', 'string', 'in:least_workload,round_robin'],
            'settings.reports\.max_export_rows' => ['sometimes', 'integer', 'min:100', 'max:50000'],
            'settings.reports\.allowed_export_roles' => ['sometimes', 'array', 'min:1'],
            'settings.reports\.allowed_export_roles.*' => ['string', Rule::exists('roles', 'name')],
            // DIR / REQ — directory, member tiers and investor requests
            'settings.modules\.membership' => ['sometimes', 'boolean'],
            'settings.modules\.startups' => ['sometimes', 'boolean'],
            'settings.modules\.opportunities' => ['sometimes', 'boolean'],
            'settings.modules\.portfolio' => ['sometimes', 'boolean'],
            'settings.modules\.portfolio_home' => ['sometimes', 'boolean'],
            'settings.modules\.requests' => ['sometimes', 'boolean'],
            'settings.modules\.network' => ['sometimes', 'boolean'],
            'settings.directory\.startups_public' => ['sometimes', 'boolean'],
            'settings.directory\.early_access_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'settings.directory\.closing_soon_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'settings.directory\.stale_after_days' => ['sometimes', 'integer', 'min:0', 'max:730'],
            'settings.directory\.updates_require_review' => ['sometimes', 'boolean'],
            'settings.directory\.visibility_limits' => ['sometimes', 'array'],
            'settings.requests\.reply_working_days' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'settings.requests\.deck_access_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.requests\.affiliate_deck_quota' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'settings.requests\.affiliate_pitch_quota' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'settings.requests\.pitch_review' => ['sometimes', 'string', 'in:all,affiliate,none'],
            'settings.requests\.reschedule_hours' => ['sometimes', 'integer', 'min:0', 'max:168'],
            'settings.requests\.rerequest_days' => ['sometimes', 'integer', 'min:0', 'max:730'],
            'settings.requests\.pitch_minutes' => ['sometimes', 'integer', 'min:5', 'max:60'],
            'settings.requests\.slot_minutes' => ['sometimes', 'integer', 'min:10', 'max:180'],
            'settings.requests\.slots_days_ahead' => ['sometimes', 'integer', 'min:3', 'max:90'],
            'settings.requests\.consent_version' => ['sometimes', 'string', 'max:20'],
            'settings.membership\.founding_free' => ['sometimes', 'boolean'],
            'settings.membership\.affiliate_fee' => ['sometimes', 'numeric', 'min:0', 'max:10000000'],
            'settings.membership\.partner_minimum' => ['sometimes', 'numeric', 'min:0', 'max:1000000000'],
            'settings.membership\.founding_seats' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.membership\.founding_seats_min' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.membership\.min_completion' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'settings.membership\.benefits_approved' => ['sometimes', 'boolean'],
            'settings.network\.affiliate_limit' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'settings.directory\.visibility_limits.*' => ['string', 'in:public,members,request'],
            // ADM-01 — {target status: permission}; only real statuses and existing permissions.
            'settings.workflow\.transition_permissions' => ['sometimes', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                $unknown = array_diff(array_keys((array) $value), OpportunityStatus::values());
                if ($unknown !== []) {
                    $fail(__('validation.in', ['attribute' => implode(', ', $unknown)]));
                }
            }],
            'settings.workflow\.transition_permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ];
    }
}
