<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\InstitutionType;
use App\Enums\InvestorKind;
use App\Enums\LegalForm;
use App\Enums\ListingCategory;
use App\Enums\MembershipTier;
use App\Enums\ProjectStage;
use App\Enums\UserType;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\NormalizesPhone;
use App\Http\Requests\Investor\UpdateProfileRequest;
use App\Support\PhoneNumbers;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * ACC-01. Besides the account fields, the web wizard may send the investor profile (same sectioned
 * shape as `UpdateProfileRequest`, under `profile`), organization details and, for entrepreneurs,
 * the first project basics (`project`, same rules as `StoreOpportunityRequest`).
 */
class RegisterRequest extends ApiRequest
{
    use NormalizesPhone;

    /**
     * Phone → E.164 before `unique:users,phone` runs (standard verification layer), and the four public registration
     * types of the site (`investor_partner`, `investor_affiliate`, `startup`, `opportunity_owner`) → account type.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizePhoneFields('phone');

        $type = (string) $this->input('type');
        if (in_array($type, ['investor_partner', 'investor_affiliate'], true)) {
            $kind = InvestorKind::tryFrom((string) $this->input('account_kind')) ?? InvestorKind::Individual;
            $this->merge([
                'type' => ($kind === InvestorKind::Individual ? UserType::InvestorIndividual : UserType::InvestorInstitutional)->value,
                'tier_requested' => $type === 'investor_partner' ? MembershipTier::Partner->value : MembershipTier::Affiliate->value,
                'investor_kind' => $kind->value,
            ]);
        } elseif (in_array($type, ['startup', 'opportunity_owner'], true)) {
            $this->merge(['type' => UserType::EntrepreneurEntity->value, 'workspace' => $type === 'startup' ? 'startup' : 'owner']);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $types = array_filter(UserType::values(), fn (string $t): bool => $t !== UserType::Staff->value);

        $profileRules = collect((new UpdateProfileRequest)->rules())
            ->mapWithKeys(fn (array $rule, string $key): array => ['profile.'.$key => $rule])
            ->all();

        return [
            'type' => ['required', 'string', 'in:'.implode(',', $types)],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', PhoneNumbers::rule(), 'unique:users,phone'],
            'password' => ['required', 'string', Password::defaults()],
            'locale' => ['nullable', 'string', 'in:ar,en'],
            'preferred_contact' => ['nullable', 'string', 'in:email,phone,whatsapp'],
            'organization_name' => ['required_if:type,investor_institutional,entrepreneur_entity', 'nullable', 'string', 'max:190'],
            'organization' => ['nullable', 'array'],
            'organization.institution_type' => ['nullable', 'string', $this->enumRule(InstitutionType::class)],
            'organization.legal_form' => ['nullable', 'string', $this->enumRule(LegalForm::class)],
            // Commercial register or licence number: asked for when a startup or an opportunity owner registers.
            'organization.cr_number' => [Rule::requiredIf(filled($this->input('workspace'))), 'nullable', 'string', 'max:50'],
            'organization.city' => ['nullable', 'string', 'max:100'],
            'consents' => ['required', 'array', 'min:2'],
            'consents.*' => ['string', 'in:privacy_policy,terms,data_accuracy'],
            'consents_version' => ['nullable', 'string', 'max:20'],

            'profile' => ['nullable', 'array'],
            ...$profileRules,

            // Member tier asked for and kind of investor; workspace of a startup / opportunity owner.
            'account_kind' => ['nullable', 'string', $this->enumRule(InvestorKind::class)],
            'investor_kind' => ['nullable', 'string', $this->enumRule(InvestorKind::class)],
            'tier_requested' => ['nullable', 'string', $this->enumRule(MembershipTier::class)],
            'workspace' => ['nullable', 'string', 'in:startup,owner'],
            'category' => [Rule::requiredIf($this->input('workspace') === 'owner'), 'nullable', 'string', $this->enumRule(ListingCategory::class)],

            'project' => ['nullable', 'array'],
            'project.name' => ['required_with:project', 'string', 'min:3', 'max:190'],
            'project.short_description' => ['nullable', 'string', 'max:280'],
            'project.sector_id' => ['nullable', 'integer', 'exists:taxonomy_terms,id'],
            'project.stage' => ['nullable', 'string', $this->enumRule(ProjectStage::class)],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v): void {
            $consents = (array) $this->input('consents', []);
            if (! in_array('privacy_policy', $consents, true) || ! in_array('terms', $consents, true)) {
                $v->errors()->add('consents', __('validation.custom.consents.required_both'));
            }
            // INV-01 — investors also declare that the information provided is accurate (stored as a consent).
            if (str_starts_with((string) $this->input('type'), 'investor') && ! in_array('data_accuracy', $consents, true)) {
                $v->errors()->add('consents.data_accuracy', __('validation.custom.consents.data_accuracy'));
            }
        });
    }
}
