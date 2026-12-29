<?php

declare(strict_types=1);

namespace App\Http\Requests\Public;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Concerns\NormalizesPhone;
use App\Support\PhoneNumbers;

/** «اطلب لقاءً تعريفيًا» — the two things the form asks a visitor for: a mobile number and an e-mail. */
class StoreProjectMeetingRequest extends ApiRequest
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
            'phone' => ['required', 'string', PhoneNumbers::rule()],
            'email' => ['required', 'string', 'email', 'max:190'],
            'website' => ['prohibited'], // honeypot
        ];
    }
}
