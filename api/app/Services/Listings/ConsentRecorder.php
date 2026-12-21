<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** PRV-02 — one immutable consent row: who, what text version, when, from where, about which record. */
class ConsentRecorder
{
    public function record(User $user, ConsentType $type, string $version, ?Model $subject = null): Consent
    {
        return Consent::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'version' => $version,
            'text_hash' => hash('sha256', $type->value.'|'.$version),
            'locale' => app()->getLocale(),
            'accepted_at' => now(),
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 1000),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }
}
