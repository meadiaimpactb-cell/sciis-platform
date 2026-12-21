<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallLead;

/** CALL — the texts filled from a lead: the opening words, the follow-up message and the summary without a name. `{caller}` is left for the screen. They go to Arabic-speaking organisations, so they are Arabic on every screen. */
final class CallMessages
{
    /** Lines of the investor summary, in order: question id (or the sector) → label key. */
    private const SUMMARY = ['sector', 'reg', 'stage', 'idea', 'use', 'val', 'valb', 'amt', 'uses', 'type', 'give', 'rev', 'revb', 'ben', 'kpi'];

    /** Papers that only exist once there is a property. */
    private const PROPERTY_PAPERS = ['deed', 'valuation', 'plans'];

    public function __construct(private readonly CallGuideService $guide) {}

    public function intro(CallLead $lead): string
    {
        return $this->fill($this->guide->current()['texts']['intro'], $lead);
    }

    /** @param array<string, mixed> $answers */
    public function followUp(CallLead $lead, array $answers): string
    {
        $docs = collect($this->guide->questions())->firstWhere('id', 'docs');
        $have = CallGuideService::picks($answers['docs'] ?? null);
        $left = array_filter($docs['options'] ?? [], fn (array $o): bool => ! in_array($o['id'], $have, true) && ! (($answers['stage'] ?? null) === 'none' && in_array($o['id'], self::PROPERTY_PAPERS, true)));

        return $this->fill($this->guide->current()['texts']['follow_up'], $lead, [
            'asset' => (string) ($answers['asset'] ?? ''),
            'date' => (string) ($answers['when'] ?? ''),
            'documents' => implode('', array_map(fn (array $o): string => "\n- ".$o['label'].($o['required'] ? ' ('.__('calls.required', [], 'ar').')' : ''), $left)),
        ]);
    }

    /** @param array<string, mixed> $answers @return array{text: string, reveals: bool} */
    public function summary(CallLead $lead, array $answers): array
    {
        $questions = array_column($this->guide->questions(), null, 'id');
        $lines = [];
        foreach (self::SUMMARY as $id) {
            $q = $questions[$id] ?? null;
            if ($id !== 'sector' && ($q === null || ! CallGuideService::visible($q, $answers) || ($id === 'valb' && ($answers['val'] ?? null) === null))) {
                continue;
            }
            $value = $id === 'sector' ? (string) $lead->sector : CallGuideService::words($q, $answers[$id] ?? null);
            if ($value !== '') {
                $lines[] = __('calls.summary.'.$id, [], 'ar').': '.(($q['type'] ?? '') === 'number' ? number_format((float) $value) : $value);
            }
        }
        $texts = $this->guide->current()['texts'];
        $body = implode("\n", $lines);

        // Free text may name the organisation by accident; the caller is told before it leaves the council.
        $plain = self::plain($body);
        $reveals = array_filter([$lead->name, $lead->contact_name, $lead->phone, $lead->email], fn (?string $v): bool => mb_strlen(self::plain((string) $v)) > 4 && str_contains($plain, self::plain((string) $v))) !== [];

        return ['text' => $texts['summary_title']."\n".$body."\n\n".$texts['summary_note'], 'reveals' => $reveals];
    }

    /** Fills {placeholders}; a line that only introduces an empty value is dropped. @param array<string, string> $values */
    private function fill(string $template, CallLead $lead, array $values = []): string
    {
        $values += ['contact' => (string) $lead->contact_name, 'organization' => $lead->name];
        $lines = array_filter(explode("\n", $template), fn (string $line): bool => preg_match_all('/\{(\w+)\}/', $line, $m) === 0 || array_filter($m[1], fn (string $k): bool => ($values[$k] ?? '{}') !== '') !== []);
        $text = strtr(implode("\n", $lines), array_combine(array_map(fn (string $k): string => '{'.$k.'}', array_keys($values)), $values));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private static function plain(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي'])));
    }
}
