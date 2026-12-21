<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ListingRequestStatus;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;

/** REQ — weekly availability of a company and the meeting times that come out of it (Riyadh time). */
class ListingAvailability
{
    public const TZ = 'Asia/Riyadh';

    /** Until a company publishes its own hours: working days, 10:00–15:00. */
    private const DEFAULT_DAYS = [
        ['weekday' => 0, 'from' => '10:00', 'to' => '15:00'], ['weekday' => 1, 'from' => '10:00', 'to' => '15:00'], ['weekday' => 2, 'from' => '10:00', 'to' => '15:00'],
        ['weekday' => 3, 'from' => '10:00', 'to' => '15:00'], ['weekday' => 4, 'from' => '10:00', 'to' => '15:00'],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{days: array<int, array{weekday: int, from: string, to: string}>, formats: array<int, string>, address: ?string, meeting_url: ?string, is_default: bool} */
    public function of(Listing $listing): array
    {
        $a = (array) ($listing->availability ?? []);
        $days = array_values((array) ($a['days'] ?? []));

        return [
            'days' => $days !== [] ? $days : self::DEFAULT_DAYS,
            'formats' => ($a['formats'] ?? []) !== [] ? array_values($a['formats']) : ['video'],
            'address' => $a['address'] ?? null,
            'meeting_url' => $a['meeting_url'] ?? null,
            'is_default' => $days === [],
        ];
    }

    /** Free starts grouped by day. @return array<int, array{date: string, slots: array<int, string>}> */
    public function slots(Listing $listing, ?int $exceptRequestId = null): array
    {
        $minutes = max(10, $this->settings->int('requests.slot_minutes', 30));
        $days = $this->of($listing)['days'];
        $now = CarbonImmutable::now(self::TZ);
        $earliest = $now->addDay();
        $busy = $this->busy($listing, $exceptRequestId);
        $out = [];

        for ($d = 1; $d <= $this->settings->int('requests.slots_days_ahead', 21); $d++) {
            $date = $now->startOfDay()->addDays($d);
            $slots = [];
            foreach ($days as $window) {
                if ((int) $window['weekday'] !== $date->dayOfWeek) {
                    continue;
                }
                $start = $date->setTimeFromTimeString($window['from']);
                $end = $date->setTimeFromTimeString($window['to']);
                for ($s = $start; $s->addMinutes($minutes)->lte($end); $s = $s->addMinutes($minutes)) {
                    if ($s->gte($earliest) && ! $this->overlaps($busy, $s, $s->addMinutes($minutes))) {
                        $slots[$s->getTimestamp()] = $s->toIso8601String();
                    }
                }
            }
            if ($slots !== []) {
                ksort($slots);
                $out[] = ['date' => $date->toDateString(), 'slots' => array_values($slots)];
            }
        }

        return $out;
    }

    public function isFree(Listing $listing, CarbonImmutable $start, ?int $exceptRequestId = null): bool
    {
        return $start->isFuture() && ! $this->overlaps($this->busy($listing, $exceptRequestId), $start, $start->addMinutes(max(10, $this->settings->int('requests.slot_minutes', 30))));
    }

    public function isPublishedSlot(Listing $listing, CarbonImmutable $start): bool
    {
        foreach ($this->slots($listing) as $day) {
            foreach ($day['slots'] as $slot) {
                if (CarbonImmutable::parse($slot)->equalTo($start)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function busy(Listing $listing, ?int $exceptRequestId): array
    {
        return ListingRequest::query()->where('listing_id', $listing->id)->where('status', ListingRequestStatus::Scheduled->value)
            ->when($exceptRequestId !== null, fn ($q) => $q->whereKeyNot($exceptRequestId))
            ->whereNotNull('starts_at')->where('ends_at', '>', now())->get(['starts_at', 'ends_at'])
            ->map(fn (ListingRequest $r): array => [CarbonImmutable::parse($r->starts_at), CarbonImmutable::parse($r->ends_at)])->all();
    }

    /** @param array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> $busy */
    private function overlaps(array $busy, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        foreach ($busy as [$from, $to]) {
            if ($start->lt($to) && $end->gt($from)) {
                return true;
            }
        }

        return false;
    }
}
