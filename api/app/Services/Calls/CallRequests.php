<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallLead;
use App\Models\User;
use App\Notifications\CallRequestedNotification;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\ReferenceNumberGenerator;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CALL — «اطلب اتصالًا»: an organisation answers the council's first matching questions on the site and lands in the call
 * desk. The questions and their options are those of the published guide, so an edit there shows on the site at once.
 */
final class CallRequests
{
    public const SETTING = 'calls.request_open';

    /** Guide questions the site asks → must they be answered. The sector is asked beside them: together, the five matching criteria. */
    public const QUESTIONS = ['reg' => true, 'stage' => true, 'type' => false, 'amt' => false];

    /** Sectors as the programme's application form names them (they are stored in Arabic, like the imported rows). */
    public const SECTORS = [
        'social' => 'اجتماعي وتنموي', 'religious' => 'ديني', 'education' => 'تعليمي', 'health' => 'صحي', 'endowment' => 'وقفي ومانح',
        'housing' => 'إسكان', 'environment' => 'بيئي', 'economic' => 'اقتصادي وريادة أعمال', 'multiple' => 'متعدد المجالات',
    ];

    public const TIMES = ['any', 'morning', 'noon', 'evening'];

    public function __construct(
        private readonly CallGuideService $guide,
        private readonly SettingsService $settings,
        private readonly ReferenceNumberGenerator $references,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function open(): bool
    {
        return $this->settings->bool(self::SETTING, true);
    }

    /** @return array<string, mixed> what the public form needs */
    public function form(): array
    {
        if (! $this->open()) {
            return ['open' => false, 'questions' => [], 'sectors' => [], 'times' => []];
        }

        return [
            'open' => true,
            'questions' => array_map(fn (array $q): array => [
                'id' => $q['id'], 'many' => $q['type'] === 'many', 'number' => $q['type'] === 'number', 'required' => self::QUESTIONS[$q['id']],
                'options' => array_map(fn (array $o): array => ['key' => $o['id'], 'label' => $this->label($q['id'], $o)], $q['options']),
            ], array_values($this->questions())),
            'sectors' => array_map(fn (string $k): array => ['key' => $k, 'label' => __('calls.request.sectors.'.$k)], array_keys(self::SECTORS)),
            'times' => array_map(fn (string $k): array => ['key' => $k, 'label' => __('calls.request.times.'.$k)], self::TIMES),
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by CallRequestRequest
     *
     * @throws ValidationException
     */
    public function store(array $data): CallLead
    {
        $answers = [];
        foreach ($this->questions() as $id => $q) {
            $answers[$id] = $this->guide->clean($q, $data['answers'][$id] ?? null);
            if ($answers[$id] === null && self::QUESTIONS[$id]) {
                throw ValidationException::withMessages(['answers.'.$id => [__('validation.required', ['attribute' => __('calls.request.attributes.'.$id)])]]);
            }
        }
        $answers = array_filter($answers, fn (mixed $v): bool => $v !== null);

        $lead = DB::transaction(function () use ($data, $answers): CallLead {
            // Sent again before anyone called: the newer words replace the first ones, and one row stays in the desk.
            $lead = CallLead::query()->where('origin', 'site')->where('phone', $data['phone'])->where('status', 'new')->whereNull('worked_at')->whereDoesntHave('attempts')->lockForUpdate()->first();
            $lead ??= new CallLead(['status' => 'new', 'origin' => 'site', 'reference_no' => $this->references->nextCallRequest()]);
            $lead->answers = $answers;
            $lead->fillFields([
                'name' => $data['name'], 'contact_name' => $data['contact_name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null,
                'sector' => self::SECTORS[$data['sector']], 'region' => $this->region($answers['reg'] ?? null), 'top_asset' => $data['about'] ?? null,
            ]);
            $lead->application = [...(array) $lead->application, 'best_time' => $data['best_time'] ?? 'any'];
            $lead->save();

            return $lead;
        });
        $this->audit->log($lead->wasRecentlyCreated ? 'call_lead.requested' : 'call_lead.requested_again', $lead, null, ['reference_no' => $lead->reference_no]);
        if ($lead->wasRecentlyCreated) {
            $this->notifications->sendToMany(User::query()->staff()->active()->permission('calls.manage')->get(), new CallRequestedNotification($lead));
        }

        return $lead;
    }

    /** @return array<string, array<string, mixed>> the asked questions as the guide has them now, by id */
    private function questions(): array
    {
        $guide = array_column($this->guide->questions(), null, 'id');
        $asked = [];
        foreach (array_keys(self::QUESTIONS) as $id) {
            if ($guide[$id]['active'] ?? false) {
                $asked[$id] = $guide[$id];
            }
        }

        return $asked;
    }

    /** The guide is written in Arabic; its original options also have an English name. @param array<string, mixed> $option */
    private function label(string $question, array $option): string
    {
        $key = 'calls.request.options.'.$question.'.'.$option['id'];

        return app()->getLocale() !== 'ar' && trans()->hasForLocale($key) ? __($key) : $option['label'];
    }

    /** «منطقة الرياض», as the application form writes it, so the desk filters both alike. */
    private function region(?string $id): ?string
    {
        $label = collect($this->questions()['reg']['options'] ?? [])->firstWhere('id', $id)['label'] ?? null;

        return $label === null ? null : ($id === 'eastern' ? 'المنطقة ' : 'منطقة ').$label;
    }
}
