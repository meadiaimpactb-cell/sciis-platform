<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallGuide;
use App\Models\CallLead;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CALL — the guide the council edits: sections and questions, the points and blockers of each option, call statuses, the
 * weights of the score, the texts read or sent to the organisation, and the answers to common questions.
 *
 * Question: {id, text, note, type, required, active, judge, scoring, options[{id, label, points, stop, solo, required}],
 * show: {question, options[], when_empty} | null}. `scoring`: `options` = the lowest points among the picks (one bad fact
 * weighs), `best` = the highest, `answered` = full points once answered, `required` = the share of required options picked.
 */
#[Scoped]
class CallGuideService
{
    public const TYPES = ['one', 'many', 'select', 'text', 'area', 'number', 'date'];

    public const CHOICES = ['one', 'many', 'select'];

    public const AXES = ['readiness', 'feasibility', 'impact'];

    public const FULL = 2;

    /** Questions the desk itself reads (matching, shortlist, messages) → options that must stay. They can be reworded, not removed. */
    public const SYSTEM = [
        'asset' => [], 'title' => [], 'reg' => [], 'stage' => ['none'], 'use' => [], 'val' => [], 'valb' => ['certified'], 'idea' => [],
        'amt' => [], 'uses' => [], 'type' => [], 'give' => [], 'rev' => [], 'revb' => [], 'ben' => [], 'kpi' => [], 'docs' => [], 'when' => [],
        'cons' => ['yes', 'after_review', 'no'],
    ];

    public const SYSTEM_STATUSES = ['new', 'done'];

    public const APPLICATION_WEIGHTS = ['asset', 'value', 'commercial', 'partnership', 'market', 'uplift', 'commitment'];

    /** @var array<string, mixed>|null */
    private ?array $current = null;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function default(): array
    {
        return json_decode((string) file_get_contents(resource_path('calls/default-guide.json')), true, 64, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function current(): array
    {
        return $this->current ??= CallGuide::query()->latest('id')->first()?->content ?? self::default();
    }

    /** Questions in use, in order, each with the axis of its section. @return list<array<string, mixed>> */
    public function questions(): array
    {
        $out = [];
        foreach ($this->current()['sections'] as $section) {
            foreach ($section['questions'] as $question) {
                if ($question['active']) {
                    $out[] = $question + ['axis' => $section['axis']];
                }
            }
        }

        return $out;
    }

    public function statusLabel(string $id): string
    {
        return (string) (collect($this->current()['statuses'])->firstWhere('id', $id)['label'] ?? $id);
    }

    /** @param array<string, mixed> $question @param array<string, mixed> $answers */
    public static function visible(array $question, array $answers): bool
    {
        $show = $question['show'] ?? null;
        if (! is_array($show)) {
            return true;
        }
        $given = self::picks($answers[$show['question']] ?? null);

        return $given === [] ? (bool) $show['when_empty'] : array_intersect($given, $show['options']) !== [];
    }

    /** @return list<string> */
    public static function picks(mixed $value): array
    {
        return array_values(array_filter(array_map('strval', (array) $value), fn (string $v): bool => $v !== ''));
    }

    /** The words of an answer (option labels, or the value itself). @param array<string, mixed> $question */
    public static function words(array $question, mixed $value): string
    {
        if (! in_array($question['type'], self::CHOICES, true)) {
            return trim((string) (is_scalar($value) ? $value : ''));
        }
        $labels = array_column($question['options'], 'label', 'id');

        return implode('، ', array_filter(array_map(fn (string $v): ?string => $labels[$v] ?? null, self::picks($value))));
    }

    /**
     * An answer as it is stored, or null when it is empty.
     *
     * @param  array<string, mixed>  $question
     *
     * @throws ValidationException
     */
    public function clean(array $question, mixed $value): mixed
    {
        $fail = fn (): never => throw ValidationException::withMessages(['answers.'.$question['id'] => [__('calls.errors.answer', ['question' => $question['text']])]]);
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (in_array($question['type'], self::CHOICES, true)) {
            $picks = self::picks($value);
            if (array_diff($picks, array_column($question['options'], 'id')) !== [] || ($question['type'] !== 'many' && count($picks) !== 1)) {
                $fail();
            }
            if ($question['type'] !== 'many') {
                return $picks[0];
            }
            // «none» beside another pick: the other pick is the fact
            $solo = array_column(array_filter($question['options'], fn (array $o): bool => $o['solo']), 'id');

            return count($picks) > 1 && array_diff($picks, $solo) !== [] ? array_values(array_diff($picks, $solo)) : $picks;
        }
        if (! is_scalar($value)) {
            $fail();
        }
        $value = trim((string) $value);

        return match ($question['type']) {
            'number' => is_numeric($value) && $value >= 0 && $value < 1e13 ? $value + 0 : $fail(),
            'date' => Validator::make(['d' => $value], ['d' => 'date_format:Y-m-d'])->passes() ? $value : $fail(),
            default => mb_strlen($value) <= CallLead::TEXT_MAX ? $value : $fail(),
        };
    }

    /** @param array<string, mixed> $content @throws ValidationException */
    public function publish(array $content, User $actor): CallGuide
    {
        $guide = CallGuide::query()->create(['content' => $this->validated($content), 'published_by' => $actor->id]);
        $this->current = $guide->content;
        $this->audit->log('call_guide.published', $guide, null, ['version' => $guide->id, 'questions' => count($this->questions())], $actor);

        return $guide;
    }

    /** @param array<string, mixed> $content @return array<string, mixed> */
    private function validated(array $content): array
    {
        $id = ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'];
        $points = ['nullable', 'integer', 'between:0,'.self::FULL];
        $data = Validator::make($content, [
            'sections' => ['required', 'array', 'min:1', 'max:15'],
            'sections.*.id' => [...$id, 'distinct'],
            'sections.*.title' => ['required', 'string', 'max:120'],
            'sections.*.note' => ['nullable', 'string', 'max:300'],
            'sections.*.axis' => ['required', Rule::in(self::AXES)],
            'sections.*.questions' => ['present', 'array', 'max:40'],
            'sections.*.questions.*.id' => [...$id, 'distinct'],
            'sections.*.questions.*.text' => ['required', 'string', 'max:400'],
            'sections.*.questions.*.note' => ['nullable', 'string', 'max:300'],
            'sections.*.questions.*.type' => ['required', Rule::in(self::TYPES)],
            'sections.*.questions.*.required' => ['required', 'boolean'],
            'sections.*.questions.*.active' => ['required', 'boolean'],
            'sections.*.questions.*.judge' => ['required', 'boolean'],
            'sections.*.questions.*.scoring' => ['nullable', Rule::in(['options', 'best', 'answered', 'required'])],
            'sections.*.questions.*.options' => ['present', 'array', 'max:40'],
            'sections.*.questions.*.options.*.id' => $id,
            'sections.*.questions.*.options.*.label' => ['required', 'string', 'max:160'],
            'sections.*.questions.*.options.*.points' => $points,
            'sections.*.questions.*.options.*.stop' => ['required', 'boolean'],
            'sections.*.questions.*.options.*.solo' => ['required', 'boolean'],
            'sections.*.questions.*.options.*.required' => ['required', 'boolean'],
            'sections.*.questions.*.show' => ['nullable', 'array'],
            'sections.*.questions.*.show.question' => ['required_with:sections.*.questions.*.show', 'string'],
            'sections.*.questions.*.show.options' => ['required_with:sections.*.questions.*.show', 'array', 'min:1'],
            'sections.*.questions.*.show.options.*' => ['string'],
            'sections.*.questions.*.show.when_empty' => ['required_with:sections.*.questions.*.show', 'boolean'],
            'statuses' => ['required', 'array', 'max:20'],
            'statuses.*.id' => [...$id, 'distinct'],
            'statuses.*.label' => ['required', 'string', 'max:60'],
            'weights' => ['required', 'array:'.implode(',', self::AXES)],
            ...array_fill_keys(array_map(fn (string $k): string => 'weights.'.$k, self::AXES), ['required', 'integer', 'between:0,100']),
            'ready_at' => ['required', 'integer', 'between:1,100'],
            'application_weights' => ['required', 'array:'.implode(',', self::APPLICATION_WEIGHTS)],
            ...array_fill_keys(array_map(fn (string $k): string => 'application_weights.'.$k, self::APPLICATION_WEIGHTS), ['required', 'integer', 'between:0,100']),
            'texts' => ['required', 'array'],
            ...array_fill_keys(['texts.intro', 'texts.promise', 'texts.closing', 'texts.summary_title', 'texts.summary_note'], ['required', 'string', 'max:1500']),
            'texts.follow_up' => ['required', 'string', 'max:3000'],
            'faq' => ['present', 'array', 'max:40'],
            'faq.*.question' => ['required', 'string', 'max:200'],
            'faq.*.answer' => ['required', 'string', 'max:1000'],
        ], [], __('calls.attributes'))->validate();

        $fail = fn (string $key, array $with = []): never => throw ValidationException::withMessages(['guide' => [__('calls.errors.'.$key, $with)]]);
        $questions = [];
        $scored = [];
        foreach ($data['sections'] as $s => $section) {
            $data['sections'][$s]['note'] = (string) ($section['note'] ?? '');
            foreach ($section['questions'] as $i => $question) {
                $choice = in_array($question['type'], self::CHOICES, true);
                $question['note'] = (string) ($question['note'] ?? '');
                $question['scoring'] ??= null;
                $question['show'] ??= null;
                $question['options'] = $choice ? array_values($question['options']) : [];
                $ids = array_column($question['options'], 'id');
                if ($choice && ($ids === [] || count($ids) !== count(array_unique($ids)))) {
                    $fail('options', ['question' => $question['text']]);
                }
                if (! $choice && $question['scoring'] !== null) {
                    $question['scoring'] = 'answered';
                }
                if ($question['scoring'] === 'required' && ! in_array(true, array_column($question['options'], 'required'), false)) {
                    $fail('required_options', ['question' => $question['text']]);
                }
                if ($question['scoring'] !== null && $question['active']) {
                    $scored[$section['axis']] = true;
                }
                $data['sections'][$s]['questions'][$i] = $questions[$question['id']] = $question;
            }
        }
        foreach ($questions as $question) {
            $on = $question['show'] ? ($questions[$question['show']['question']] ?? null) : null;
            if ($question['show'] && ($on === null || $on['id'] === $question['id'] || array_diff($question['show']['options'], array_column($on['options'], 'id')) !== [])) {
                $fail('condition', ['question' => $question['text']]);
            }
        }
        $types = array_column(array_merge(...array_column(self::default()['sections'], 'questions')), 'type', 'id');
        foreach (self::SYSTEM as $key => $options) {
            $question = $questions[$key] ?? null;
            if ($question === null || $question['type'] !== $types[$key] || array_diff($options, array_column($question['options'], 'id')) !== []) {
                $fail('system_question', ['question' => $question['text'] ?? $key]);
            }
        }
        if (count($scored) < count(self::AXES)) {
            $fail('axis');
        }
        if (array_sum($data['weights']) !== 100 || array_sum($data['application_weights']) !== 100) {
            $fail('weights');
        }
        $statuses = array_column($data['statuses'], 'id');
        if (array_diff(self::SYSTEM_STATUSES, $statuses) !== [] || CallLead::query()->whereNotIn('status', $statuses)->exists()) {
            $fail('statuses');
        }

        return $data;
    }
}
