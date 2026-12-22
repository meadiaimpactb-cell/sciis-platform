<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Http\Middleware\LatinDigits;
use App\Models\CallLead;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use JsonException;
use Maatwebsite\Excel\Exceptions\NoTypeDetectedException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception;
use stdClass;

/**
 * CALL — brings organisations in from the application form's sheet (xlsx / csv) or from the council's earlier one-page
 * tool (the .html file itself), and answers recorded in that tool from its backup (.json). Importing the same file again
 * adds nothing twice, and never replaces what was recorded on the platform.
 */
final class LeadImporter
{
    public const EXTENSIONS = ['xlsx', 'csv', 'html', 'htm', 'json'];

    public const MAX_ROWS = 2000;

    /**
     * @return array{kind: string, total: int, new: int, existing: int, skipped: int, answers: int, sample: list<array<string, ?string>>}
     *
     * @throws ValidationException
     */
    public function run(UploadedFile $file, User $actor, bool $save, bool $update = false): array
    {
        try {
            return match (strtolower($file->getClientOriginalExtension())) {
                'json' => $this->restore((string) $file->get(), $actor, $save),
                'html', 'htm' => $this->leads($this->fromPage((string) $file->get()), $save, $update),
                default => $this->leads($this->fromSheet($file), $save, $update),
            };
        } catch (JsonException|Exception|NoTypeDetectedException) {
            $this->fail('unreadable');
        }
    }

    /**
     * @param  list<array{row: int, fields: array<string, ?string>}>  $rows
     * @return array<string, mixed>
     */
    private function leads(array $rows, bool $save, bool $update): array
    {
        if (count($rows) > self::MAX_ROWS) {
            $this->fail('too_many');
        }
        $known = CallLead::query()->whereNotNull('source_key')->pluck('id', 'source_key');
        $seen = [];
        $new = $existing = $skipped = 0;
        $sample = [];
        DB::transaction(function () use ($rows, $save, $update, $known, &$seen, &$new, &$existing, &$skipped, &$sample): void {
            foreach ($rows as ['row' => $row, 'fields' => $fields]) {
                $name = trim((string) ($fields['name'] ?? ''));
                if (mb_strlen($name) < 2) {
                    $skipped++;

                    continue;
                }
                // The same organisation may have applied twice: its rows are told apart by their order in the file.
                $base = implode('|', [preg_replace('/\D/', '', (string) ($fields['licence_no'] ?? '')), preg_replace('/\D/', '', (string) ($fields['phone'] ?? '')), $name]);
                $seen[$base] = ($seen[$base] ?? 0) + 1;
                $key = sha1($base.'#'.$seen[$base]);
                if (count($sample) < 5) {
                    $sample[] = self::line($fields);
                }
                $id = $known[$key] ?? null;
                $id === null ? $new++ : $existing++;
                if ($save && ($id === null || $update)) {
                    $lead = $id === null ? new CallLead(['source_key' => $key]) : CallLead::query()->findOrFail($id);
                    $lead->fill(['source_row' => $row])->fillFields($fields)->save();
                }
            }
        });
        if ($new + $existing === 0) {
            $this->fail('no_rows');
        }

        return ['kind' => 'leads', 'total' => $new + $existing, 'new' => $new, 'existing' => $existing, 'skipped' => $skipped, 'answers' => 0, 'sample' => $sample];
    }

    /** @return list<array{row: int, fields: array<string, ?string>}> */
    private function fromPage(string $html): array
    {
        if (preg_match('#<script[^>]*\bid="data"[^>]*>(.*?)</script>#s', $html, $m) !== 1) {
            $this->fail('not_the_tool');
        }

        return array_map(fn (array $d): array => [
            'row' => (int) ($d['_r'] ?? 0),
            'fields' => array_map(fn (string $letter): ?string => isset($d[$letter]) ? LatinDigits::toLatin((string) $d[$letter]) : null, CallLead::FIELDS),
        ], array_values(json_decode($m[1], true, 16, JSON_THROW_ON_ERROR)));
    }

    /**
     * Columns are found by their heading (ours, in either language); a sheet without them must follow the original form.
     *
     * @return list<array{row: int, fields: array<string, ?string>}>
     */
    private function fromSheet(UploadedFile $file): array
    {
        $sheet = Excel::toArray(new stdClass, $file)[0] ?? [];
        $names = [];
        foreach (['ar', 'en'] as $locale) {
            foreach ((array) Lang::get('calls.fields', [], $locale) as $field => $label) {
                $names[self::heading((string) $label)] = $field;
            }
        }
        $columns = [];
        foreach ($sheet[0] ?? [] as $i => $cell) {
            $field = $names[self::heading((string) $cell)] ?? null;
            if ($field !== null) {
                $columns[$field] ??= $i;
            }
        }
        if (! isset($columns['name'])) {
            if (count($sheet[0] ?? []) < 25) {
                $this->fail('headings');
            }
            $columns = array_map(fn (string $letter): int => ord($letter) - ord('A'), CallLead::FIELDS);
        }

        $rows = [];
        foreach (array_slice($sheet, 1, null, true) as $i => $cells) {
            if (array_filter($cells, fn (mixed $c): bool => trim((string) $c) !== '') !== []) {
                $rows[] = ['row' => $i + 1, 'fields' => array_map(fn (int $c): ?string => isset($cells[$c]) ? LatinDigits::toLatin(trim((string) $cells[$c])) : null, $columns)];
            }
        }

        return $rows;
    }

    /**
     * The earlier tool's backup, {rec: {row: {a, status, next, notes, log, out, exc, am, mnotes, mnAt, todo}}, star: {row: 1|-1},
     * custom: [{r, B…Y, S1, S2, added, by}]}: fills only what is still empty here, and brings the opportunities that were
     * added by hand in that tool.
     *
     * @return array<string, mixed>
     */
    private function restore(string $json, User $actor, bool $save): array
    {
        $backup = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (! is_array($backup) || ! is_array($backup['rec'] ?? null)) {
            $this->fail('not_a_backup');
        }
        $stars = array_filter((array) ($backup['star'] ?? []));
        $guide = CallGuideService::default(); // the words that tool used
        $questions = array_column(array_merge(...array_column($guide['sections'], 'questions')), null, 'id');
        $statuses = array_column($guide['statuses'], 'id', 'label');
        $leads = CallLead::query()->whereNotNull('source_row')->get()->keyBy('source_row');
        $matched = $skipped = $answers = $added = 0;
        $sample = [];
        DB::transaction(function () use ($backup, $stars, $questions, $statuses, $leads, $actor, $save, &$matched, &$skipped, &$answers, &$added, &$sample): void {
            $own = $this->custom((array) ($backup['custom'] ?? []), $actor, $save, $added);
            foreach ($backup['rec'] + array_fill_keys(array_keys($stars), []) as $row => $rec) {
                $lead = $leads[(int) $row] ?? $own[(int) $row] ?? null;
                if ($lead === null) {
                    $skipped++;

                    continue;
                }
                $matched++;
                $given = self::oldAnswers((array) ($rec['a'] ?? []), $questions);
                $answers += count(array_diff_key($given, (array) $lead->answers));
                if (count($sample) < 5) {
                    $sample[] = self::line($lead->only(['name', 'city', 'sector', 'contact_name', 'phone']));
                }
                if (! $save) {
                    continue;
                }
                $next = (string) ($rec['next'] ?? '');
                $said = fn (string $key, int $max): ?string => ($text = LatinDigits::toLatin(trim((string) ($rec[$key] ?? '')))) === '' ? null : mb_substr($text, 0, $max);
                $lead->fill([
                    'answers' => (array) $lead->answers + $given,
                    'status' => $lead->status === 'new' ? ($statuses[(string) ($rec['status'] ?? '')] ?? 'new') : $lead->status,
                    'next_on' => $lead->next_on ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $next) === 1 ? $next : null),
                    'notes' => $lead->notes ?: $said('notes', CallLead::TEXT_MAX),
                    'outcome' => $lead->outcome ?? (in_array($rec['out'] ?? null, CallLead::OUTCOMES, true) ? $rec['out'] : null),
                    'exceptional' => $lead->exceptional || ! empty($rec['exc']),
                    'account_manager' => $lead->account_manager ?: $said('am', 150),
                    'todo' => $lead->todo ?: $said('todo', 2000),
                ]);
                if ($lead->meeting_notes === null && ($written = RichText::clean(LatinDigits::toLatin((string) ($rec['mnotes'] ?? '')))) !== null) {
                    $lead->fill(['meeting_notes' => $written, 'meeting_notes_at' => self::moment($rec['mnAt'] ?? null) ?? now(), 'meeting_notes_by' => $actor->id]);
                }
                if ($lead->isDirty()) {
                    $lead->fill(['worked_by' => $lead->worked_by ?? $actor->id, 'worked_at' => $lead->worked_at ?? now()])->save();
                }
                foreach ((array) ($rec['log'] ?? []) as $at) {
                    $at = self::moment($at);
                    if ($at !== null) {
                        $lead->attempts()->firstOrCreate(['created_at' => $at], ['user_id' => $actor->id]);
                    }
                }
                if (isset($stars[$row])) {
                    $lead->marks()->firstOrCreate(['user_id' => $actor->id], ['value' => (int) $stars[$row] <=> 0]);
                }
            }
        });
        if ($matched + $added === 0) {
            $this->fail('no_match');
        }

        return ['kind' => 'answers', 'total' => $matched, 'new' => $added, 'existing' => $matched, 'skipped' => $skipped, 'answers' => $answers, 'sample' => $sample];
    }

    /**
     * Opportunities added by hand in that tool, by the row number it gave them. One already here (same licence, mobile and
     * name) is found again, not added twice.
     *
     * @param  array<int, mixed>  $custom
     * @return array<int, CallLead>
     */
    private function custom(array $custom, User $actor, bool $save, int &$added): array
    {
        $own = [];
        foreach (array_slice($custom, 0, self::MAX_ROWS) as $c) {
            $fields = is_array($c) ? array_map(fn (string $letter): ?string => isset($c[$letter]) && is_scalar($c[$letter]) ? LatinDigits::toLatin((string) $c[$letter]) : null, CallLead::FIELDS + ['solvency' => 'S1', 'partnership' => 'S2']) : [];
            $name = trim((string) ($fields['name'] ?? ''));
            if (mb_strlen($name) < 2 || ! is_numeric($c['r'] ?? null)) {
                continue;
            }
            $key = sha1(implode('|', ['manual', preg_replace('/\D/', '', (string) $fields['licence_no']), preg_replace('/\D/', '', (string) $fields['phone']), $name]));
            $lead = CallLead::query()->where('source_key', $key)->first();
            if ($lead === null) {
                $added++;
                $lead = (new CallLead(['source_key' => $key, 'status' => 'new', 'origin' => 'manual', 'created_by' => $actor->id]))->fillFields($fields);
                $by = LatinDigits::toLatin(trim((string) (is_scalar($c['by'] ?? null) ? $c['by'] : '')));
                $lead->application = [...(array) $lead->application, 'added_by' => $by === '' ? null : mb_substr($by, 0, 150)];
                if ($save) {
                    $lead->created_at = self::moment($c['added'] ?? null) ?? now();
                    $lead->save();
                }
            }
            $own[(int) $c['r']] = $lead;
        }

        return $own;
    }

    /** A moment as that tool wrote it («2026-12-20 10:15»), null when it is not one. */
    private static function moment(mixed $at): ?Carbon
    {
        return is_scalar($at) && trim((string) $at) !== ''
            ? rescue(fn (): Carbon => Carbon::parse(LatinDigits::toLatin((string) $at))->setTimezone(config('app.timezone'))->startOfSecond(), null, false)
            : null;
    }

    /**
     * That tool stored the words of an option; here its id is stored.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, array<string, mixed>>  $questions
     * @return array<string, mixed>
     */
    private static function oldAnswers(array $old, array $questions): array
    {
        $out = [];
        foreach ($old as $id => $value) {
            $q = $questions[$id] ?? null;
            if ($q === null) {
                continue;
            }
            if (in_array($q['type'], CallGuideService::CHOICES, true)) {
                $ids = array_column($q['options'], 'id', 'label');
                $picks = array_values(array_filter(array_map(fn (string $v): ?string => $ids[trim(str_replace(' *', '', $v))] ?? null, CallGuideService::picks($value))));
                $value = $q['type'] === 'many' ? $picks : ($picks[0] ?? null);
            } elseif ($q['type'] === 'number') {
                $value = is_numeric($value) ? $value + 0 : null;
            } else {
                $value = is_scalar($value) ? LatinDigits::toLatin(mb_substr(trim((string) $value), 0, CallLead::TEXT_MAX)) : null;
            }
            if ($value !== null && $value !== '' && $value !== []) {
                $out[$id] = $value;
            }
        }

        return $out;
    }

    /** @param array<string, ?string> $fields @return array<string, ?string> */
    private static function line(array $fields): array
    {
        return array_intersect_key($fields, array_flip(['name', 'city', 'sector', 'contact_name', 'phone']));
    }

    private static function heading(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s:*؟?]+/u', '', $text));
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['file' => [__('calls.errors.'.$key, ['max' => self::MAX_ROWS])]]);
    }
}
