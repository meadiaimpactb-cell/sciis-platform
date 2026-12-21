<?php

declare(strict_types=1);

namespace App\Http\Requests\Public;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\NormalizesPhone;
use App\Models\CallLead;
use App\Services\Calls\CallRequests;
use App\Support\PhoneNumbers;
use Illuminate\Validation\Rule;

/** CALL — «اطلب اتصالًا». The answers to the guide's questions are checked by the guide itself (CallRequests). */
class CallRequestRequest extends ApiRequest
{
    use NormalizesPhone;

    protected function prepareForValidation(): void
    {
        $this->normalizePhoneFields('phone');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:'.CallLead::COLUMNS['name']],
            'contact_name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', PhoneNumbers::rule()],
            'email' => ['nullable', 'email', 'max:190'],
            'sector' => ['required', Rule::in(array_keys(CallRequests::SECTORS))],
            'answers' => ['required', 'array:'.implode(',', array_keys(CallRequests::QUESTIONS))],
            'best_time' => ['nullable', Rule::in(CallRequests::TIMES)],
            'about' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
            'website' => ['prohibited'], // honeypot
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('calls.request.attributes');
    }
}
