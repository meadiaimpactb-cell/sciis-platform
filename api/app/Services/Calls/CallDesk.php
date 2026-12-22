<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallAttempt;
use App\Models\CallLead;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** CALL — leads as the call desk shows them. */
final class CallDesk
{
    /** @var array{licence: array<string, array<int, string>>, phone: array<string, array<int, string>>}|null licence / phone → names of the leads that share it, for spotting repeats */
    private ?array $index = null;

    public function __construct(
        private readonly CallGuideService $guide,
        private readonly ApplicationReader $reader,
        private readonly CallAssessment $assessment,
        private readonly CallMessages $messages,
    ) {}

    /**
     * Every lead at once: a programme has a few hundred at most, and the lists, the matching and the shortlist all filter
     * the same rows on the screen. ponytail: page this on the server if a programme ever brings thousands.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(User $viewer): array
    {
        $leads = CallLead::query()->with(['marks', 'worker:id,name', 'creator:id,name'])->withCount('attempts')->withMax('attempts', 'created_at')->orderBy('source_row')->orderBy('id')->get();
        $this->index = self::index($leads);

        return $leads->map(fn (CallLead $lead): array => $this->row($lead, $viewer))->sortBy('priority')->values()->all();
    }

    /** @return array<string, mixed> */
    public function row(CallLead $lead, User $viewer): array
    {
        $lead->loadMissing(['marks', 'worker:id,name', 'creator:id,name']);
        if ($lead->attempts_count === null) {
            $lead->loadCount('attempts')->loadMax('attempts', 'created_at');
        }
        $a = (array) $lead->answers;
        $result = $this->assessment->of($a);
        $application = $this->reader->score($lead);
        $marks = $lead->marks;
        $e164 = $lead->e164();
        [$good, $gaps] = $this->reasons($a, $result);
        if ($lead->origin === 'site' && (int) $lead->attempts_count === 0) {
            array_unshift($gaps, __('calls.reasons.from_site')); // its answers were typed on the site, nobody has confirmed them
        }

        return [
            'id' => $lead->uuid, 'source_row' => $lead->source_row, 'name' => $lead->name, 'city' => $lead->city, 'region' => $lead->region, 'sector' => $lead->sector,
            'contact_name' => $lead->contact_name, 'contact_role' => $lead->contact_role, 'phone' => $lead->phone,
            'whatsapp' => $e164 !== null ? ltrim($e164, '+') : null, 'email' => $lead->email,
            'asset' => mb_substr($lead->field('top_asset'), 0, 150),
            'priority' => ApplicationReader::priority($lead), 'status' => $lead->status, 'next_on' => $lead->next_on?->format('Y-m-d'),
            'origin' => $lead->origin ?? 'file', 'reference_no' => $lead->reference_no, 'requested_at' => $lead->origin === 'site' ? $lead->created_at?->toIso8601String() : null,
            // an opportunity the team added itself says when and by whom (a name typed in the earlier tool, when it came from its backup)
            'added_at' => $lead->origin === 'manual' ? $lead->created_at?->toIso8601String() : null,
            'added_by' => $lead->origin === 'manual' ? ($lead->field('added_by') ?: $lead->creator?->name) : null,
            // what the team concluded: shared by everyone, unlike each caller's own shortlist
            'outcome' => $lead->outcome, 'exceptional' => (bool) $lead->exceptional, 'account_manager' => $lead->account_manager, 'todo' => $lead->todo,
            'mark' => (int) ($marks->firstWhere('user_id', $viewer->id)?->value ?? 0),
            'team_marks' => $marks->where('value', 1)->where('user_id', '!=', $viewer->id)->count(),
            'attempts' => (int) $lead->attempts_count, 'last_attempt' => $this->iso($lead->attempts_max_created_at),
            'worked_by' => $lead->worker?->name, 'worked_at' => $lead->worked_at?->toIso8601String(),
            'duplicate_of' => $this->twins($lead)['licence'] !== [] ? self::licence($lead) : null,
            'application_score' => $application['score'], 'application_good' => $application['good'], 'application_gaps' => $application['gaps'],
            'started' => $result['started'], 'score' => $result['score'], 'axes' => $result['axes'], 'verdict' => $result['verdict'],
            'verdict_label' => trans_choice('calls.verdicts.'.$result['verdict'], count($result['missing']), ['count' => count($result['missing'])]),
            'missing' => count($result['missing']), 'blockers' => $result['blockers'], 'good' => $good, 'gaps' => $gaps,
            // the five criteria of matching
            'match' => ['region' => $a['reg'] ?? $this->regionId($lead->region), 'asked_region' => $a['reg'] ?? null, 'stage' => $a['stage'] ?? null, 'types' => CallGuideService::picks($a['type'] ?? null), 'amount' => $a['amt'] ?? null, 'asset' => $a['asset'] ?? null],
        ];
    }

    /** @return array<string, mixed> */
    public function show(CallLead $lead, User $viewer): array
    {
        $a = (array) $lead->answers;

        return $this->row($lead, $viewer) + [
            'fields' => array_map($lead->field(...), array_combine($keys = array_keys(CallLead::FIELDS + CallLead::PARTS), $keys)),
            'flags' => ApplicationReader::flags($lead, $this->twins($lead)),
            'answers' => (object) $a, 'notes' => $lead->notes,
            'meeting_notes' => $lead->meeting_notes, 'meeting_notes_at' => $lead->meeting_notes_at?->toIso8601String(), 'meeting_notes_by' => $lead->noteWriter?->name,
            'attempt_log' => $lead->attempts()->with('user:id,name')->get()->map(fn (CallAttempt $t): array => ['id' => $t->id, 'at' => $t->created_at?->toIso8601String(), 'by' => $t->user?->name, 'mine' => $t->user_id === $viewer->id])->all(),
            'texts' => ['intro' => $this->messages->intro($lead), 'follow_up' => $this->messages->followUp($lead, $a), 'summary' => $this->messages->summary($lead, $a)],
            'account' => $this->account($lead, $viewer),
        ];
    }

    /** Why a called lead is worth attention, and what still needs checking. @param array<string, mixed> $a @param array<string, mixed> $result @return array{0: list<string>, 1: list<string>} */
    private function reasons(array $a, array $result): array
    {
        if (! $result['started']) {
            return [[], [__('calls.reasons.not_called')]];
        }
        $questions = array_column($this->guide->questions(), null, 'id');
        $say = fn (string $id): string => isset($questions[$id]) && CallGuideService::visible($questions[$id], $a) ? CallGuideService::words($questions[$id], $a[$id] ?? null) : '';
        $good = [
            $say('idea'), $say('stage'),
            $say('amt') !== '' ? __('calls.reasons.amount', ['amount' => number_format((float) $say('amt'))]) : '',
            $say('title'), ($a['valb'] ?? null) === 'certified' ? $say('valb') : '',
            $say('revb') !== '' ? __('calls.reasons.income', ['basis' => $say('revb')]) : '',
            $say('ben') !== '' ? __('calls.reasons.beneficiaries', ['who' => $say('ben')]) : '',
        ];
        $gaps = [
            $result['missing'] !== [] ? trans_choice('calls.reasons.missing', count($result['missing']), ['count' => count($result['missing'])]) : '',
            ! isset($a['cons']) ? __('calls.reasons.no_consent') : '',
            CallGuideService::picks($a['docs'] ?? null) === [] ? __('calls.reasons.no_documents') : '',
        ];

        return [array_values(array_filter($good)), array_values(array_filter($gaps))];
    }

    /** Rows of the same organisation (licence), and of other organisations reached on the same number. @return array{licence: list<string>, phone: list<string>} */
    private function twins(CallLead $lead): array
    {
        $this->index ??= self::index(CallLead::query()->get(['id', 'name', 'licence_no', 'phone', 'source_row']));
        $self = [$lead->id => true];
        $licence = array_diff_key($this->index['licence'][self::licence($lead)] ?? [], $self);
        $phone = array_diff_key($this->index['phone'][(string) $lead->phone] ?? [], $self, $licence);

        return ['licence' => array_values($licence), 'phone' => array_values($phone)];
    }

    /** @param Collection<int, CallLead> $leads @return array{licence: array<string, array<int, string>>, phone: array<string, array<int, string>>} */
    private static function index(Collection $leads): array
    {
        $index = ['licence' => [], 'phone' => []];
        foreach ($leads as $lead) {
            $label = $lead->name.($lead->source_row !== null ? ' ('.__('calls.row', ['n' => $lead->source_row]).')' : '');
            foreach (['licence' => self::licence($lead), 'phone' => (string) $lead->phone] as $by => $value) {
                if ($value !== '') {
                    $index[$by][$value][$lead->id] = $label;
                }
            }
        }

        return $index;
    }

    private static function licence(CallLead $lead): string
    {
        return ltrim((string) preg_replace('/\D+/', '', (string) $lead->licence_no), '0');
    }

    /** A region written in words («المنطقة الشرقية») as one of the guide's region options. */
    public function regionId(?string $region): ?string
    {
        $options = collect($this->guide->questions())->firstWhere('id', 'reg')['options'] ?? [];
        foreach ($options as $o) {
            if (str_contains((string) $region, $o['label'])) {
                return $o['id'];
            }
        }

        return null;
    }

    /** The organisation's own account and latest application on the platform, once it has registered. @return array<string, mixed>|null */
    private function account(CallLead $lead, User $viewer): ?array
    {
        $e164 = $lead->e164();
        $email = mb_strtolower((string) $lead->email);
        if ($e164 === null && $email === '') {
            return null;
        }
        $user = User::query()->where('type', '!=', 'staff')->where(fn ($q) => $q->when($e164 !== null, fn ($w) => $w->orWhere('phone', $e164))->when($email !== '', fn ($w) => $w->orWhere('email', $email)))->first();
        if ($user === null) {
            return null;
        }
        $application = $viewer->can('opportunities.view') ? Opportunity::query()->where('owner_user_id', $user->id)->latest('id')->first() : null;

        return ['since' => $user->created_at?->toIso8601String(), 'opportunity' => $application !== null ? ['uuid' => $application->uuid, 'name' => $application->name, 'status' => $application->status->value] : null];
    }

    private function iso(mixed $at): ?string
    {
        return $at === null ? null : Carbon::parse($at)->toIso8601String();
    }
}
