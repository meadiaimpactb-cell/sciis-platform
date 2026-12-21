<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallLead;

/**
 * CALL — what the application form alone says, before anyone calls: the order to call in, what to watch for in the
 * conversation, and a first score. The answers are free Arabic text, so these are readings of wording, not facts.
 */
final class ApplicationReader
{
    public function __construct(private readonly CallGuideService $guide) {}

    public static function hasNoAsset(CallLead $lead): bool
    {
        return preg_match('/^(لا ?يوجد|تحت طلب|نحن لدينا الرغبة)/u', $lead->field('ownership')) === 1
            || preg_match('/^(لا ?يوجد|\.|إيجاد عقار)/u', $lead->field('top_asset')) === 1;
    }

    /** 1 = start with it, 2 = needs clarifying, 3 = no asset shows. */
    public static function priority(CallLead $lead): int
    {
        return match (true) {
            $lead->origin === 'site' => (((array) $lead->answers)['stage'] ?? null) === 'none' ? 3 : 1, // it asked for the call itself
            self::hasNoAsset($lead) => 3,
            str_starts_with($lead->field('ownership'), 'نعم') && str_contains($lead->field('goals'), 'مستثمرين أو شركاء') && self::committed($lead) => 1,
            default => 2,
        };
    }

    /** @param array{licence: list<int>, phone: list<int>} $twins rows of other leads with the same licence / phone @return list<string> */
    public static function flags(CallLead $lead, array $twins): array
    {
        $flags = [];
        $all = implode(' ', array_map($lead->field(...), ['top_asset', 'description', 'asset_types', 'liquidity']));
        $noAsset = self::hasNoAsset($lead);
        if ($twins['licence'] !== []) {
            $flags[] = __('calls.flags.duplicate', ['names' => implode('، ', $twins['licence'])]);
        }
        if ($twins['phone'] !== []) {
            $flags[] = __('calls.flags.same_phone', ['names' => implode('، ', $twins['phone'])]);
        }
        if ($lead->origin === 'site') { // it filled the short form of the site, not the application the readings below are about
            $flags[] = __('calls.flags.site', ['time' => __('calls.request.times.'.($lead->field('best_time') ?: 'any'))]);

            return $flags;
        }
        if ($lead->e164() === null) {
            $flags[] = $lead->email ? __('calls.flags.phone', ['email' => $lead->email]) : __('calls.flags.no_phone');
        }
        if ($noAsset) {
            $flags[] = __('calls.flags.no_asset');
        }
        if (preg_match('/عظم|تشطيب|تحت ال[إا]نشاء|غير مكتمل|[إا]كمال المبنى|[إا]كمال المشروع|لاكمال/u', $all) === 1) {
            $flags[] = __('calls.flags.unfinished');
        }
        if (str_contains($lead->field('ownership').$lead->entity_type.$lead->field('top_asset'), 'وقف')) {
            $flags[] = __('calls.flags.waqf');
        }
        $count = $lead->field('asset_count');
        if ($count !== '' && ! str_contains($count, 'أصل واحد') && ! $noAsset) {
            $flags[] = __('calls.flags.many_assets', ['count' => $count]);
        }
        $liquidity = $lead->field('liquidity');
        if ($liquidity !== '' && mb_strlen($liquidity) < 14) {
            $flags[] = __('calls.flags.short_liquidity', ['answer' => $liquidity]);
        }
        $value = $lead->field('total_value');
        if ($value === '0' || preg_match('/[0-9]|مليون|ملايين|مليار|ألف/u', $value) !== 1) {
            $flags[] = __('calls.flags.no_value');
        }
        if (! self::committed($lead)) {
            $flags[] = __('calls.flags.reserved');
        }

        return $flags;
    }

    /** @return array{score: int, good: list<string>, gaps: list<string>} */
    public function score(CallLead $lead): array
    {
        $w = $this->guide->current()['application_weights'];
        $text = $lead->field('top_asset').' '.$lead->field('description');
        $value = self::money($lead->field('total_value'));
        $open = preg_match('/مشارك|شراك|للشراكة|استعداد|مستعد|لا ?مانع|لامنع|ولا تمانع/u', $lead->field('liquidity')) === 1;
        $place = (preg_split('/\s*[-ـ–،]\s*/u', $lead->field('city'))[0] ?? '').' | '.$lead->field('top_asset');
        $place = (string) preg_replace(['/منطقة (مكة المكرمة|المدينة المنورة|الرياض)/u', '/طريق [^،.\n]*/u'], '', $place);

        $parts = [
            'asset' => self::hasNoAsset($lead) ? 0 : 1,
            'value' => match (true) {
                $value >= 2e7 => 1, $value >= 5e6 => 0.75, $value >= 1e6 => 0.5, $value > 0 => 0.25, default => 0
            },
            'commercial' => preg_match('/تجاري|فندق|شارع رئيس|شارع عام|الشارع العام|الحرم|محطة/u', $text),
            'partnership' => ($open ? 2 / 3 : 0) + (str_contains($lead->field('goals'), 'مستثمرين أو شركاء') ? 1 / 3 : 0),
            'market' => preg_match('/(^|[^ء-ي])[بو]?(الرياض|جد[ةه]|مك[ةه]|المدينة المنورة|الدمام|الخبر)(?![ء-ي])/u', $place),
            'uplift' => preg_match('/غير مست|جزئي|فرص|معط|متعط/u', $lead->field('utilisation')),
            'commitment' => self::committed($lead) ? 1 : 0,
        ];
        $score = 0;
        $good = $gaps = [];
        foreach ($parts as $key => $share) {
            $score += $share * $w[$key];
            if ($share > 0) {
                $good[] = __('calls.application.'.$key, ['value' => mb_substr($lead->field('total_value'), 0, 40)]);
            } elseif (in_array($key, ['asset', 'value', 'partnership', 'commitment'], true)) {
                $gaps[] = __('calls.application.no_'.$key);
            }
        }

        return ['score' => (int) round($score), 'good' => $good, 'gaps' => $gaps];
    }

    /** The amount meant by «30.000.000», «60مليون», «مليون ونصف» …, 0 when none is said. */
    public static function money(string $text): float
    {
        if (str_contains($text, 'مليار')) {
            return 1e9;
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(ملي|ملاي|الف|ألف)/u', $text, $m) === 1) {
            return (float) $m[1] * (str_contains($m[2], 'ف') ? 1e3 : 1e6);
        }
        if (preg_match('/\d{1,3}(?:[.,]\d{3})+/', $text, $m) === 1) {
            return (float) str_replace(['.', ','], '', $m[0]);
        }
        if (preg_match('/\d{5,}/', $text, $m) === 1) {
            return (float) $m[0];
        }

        return match (true) {
            str_contains($text, 'مائة مليون') => 1e8,
            str_contains($text, 'عشرات الملايين') => 1e7,
            preg_match('/مليوني|مليونا|[إا]ثنين مليون/u', $text) === 1 => 2e6,
            preg_match('/مليون/u', $text) === 1 => preg_match('/نصف|خمسم/u', $text) === 1 ? 1.5e6 : 1e6,
            default => 0.0,
        };
    }

    private static function committed(CallLead $lead): bool
    {
        return $lead->field('team_commitment') === 'نعم' && $lead->field('data_commitment') === 'نعم';
    }
}
