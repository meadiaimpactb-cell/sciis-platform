<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Support\PhoneNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** CALL — an organisation that applied to the programme, with everything recorded during its calls. */
class CallLead extends Model
{
    use HasUuid;

    /** Fields of the application → column letter in the original form's sheet, in the order of that sheet. */
    public const FIELDS = [
        'name' => 'B', 'licence_no' => 'C', 'founded_on' => 'D', 'region' => 'E', 'city' => 'F', 'entity_type' => 'G', 'sector' => 'H',
        'contact_name' => 'I', 'contact_role' => 'J', 'phone' => 'K', 'email' => 'L', 'team' => 'M', 'ownership' => 'N',
        'asset_types' => 'O', 'asset_count' => 'P', 'total_value' => 'Q', 'description' => 'R', 'liquidity' => 'S', 'utilisation' => 'T',
        'top_asset' => 'U', 'goals' => 'V', 'team_commitment' => 'W', 'data_commitment' => 'X', 'reason' => 'Y',
    ];

    /** Fields with a column of their own and its length; the others live in `application`. */
    public const COLUMNS = [
        'name' => 190, 'licence_no' => 40, 'founded_on' => 20, 'region' => 80, 'city' => 120, 'entity_type' => 80, 'sector' => 80,
        'contact_name' => 150, 'contact_role' => 150, 'phone' => 40, 'email' => 190,
    ];

    /**
     * The two halves of `liquidity`, which the form for an opportunity added by hand asks one by one. They are kept beside
     * the answer they make up, so the form opens again as it was filled.
     */
    public const PARTS = ['solvency' => 190, 'partnership' => 190];

    public const TEXT_MAX = 5000;

    /** What the team concluded about an opportunity; «exceptional» is a mark of its own beside either. */
    public const OUTCOMES = ['info', 'ready'];

    protected $fillable = [
        'source_key', 'source_row', 'origin', 'reference_no', 'name', 'licence_no', 'founded_on', 'region', 'city', 'entity_type', 'sector', 'contact_name',
        'contact_role', 'phone', 'email', 'application', 'status', 'next_on', 'notes', 'answers', 'worked_by', 'worked_at',
        'outcome', 'exceptional', 'account_manager', 'meeting_notes', 'meeting_notes_at', 'meeting_notes_by', 'todo', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'application' => 'array', 'answers' => 'array', 'next_on' => 'date', 'worked_at' => 'datetime', 'source_row' => 'integer',
            'exceptional' => 'boolean', 'meeting_notes_at' => 'datetime',
        ];
    }

    /** @var array{0: mixed, 1: array<string, mixed>}|null the stored form and its decoded fields */
    private ?array $form = null;

    public function attempts(): HasMany
    {
        return $this->hasMany(CallAttempt::class)->orderBy('created_at')->orderBy('id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(CallMark::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worked_by');
    }

    /** Who added it by hand. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Who last wrote in the meeting notes. */
    public function noteWriter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'meeting_notes_by');
    }

    /** A field of the application form, wherever it is stored ('' when it was left empty). */
    public function field(string $key): string
    {
        if (isset(self::COLUMNS[$key])) {
            return trim((string) $this->getAttribute($key));
        }
        // the cast decodes the whole form on every read, and a list reads it dozens of times per row
        $raw = $this->getAttributes()['application'] ?? null;
        if ($this->form === null || $this->form[0] !== $raw) {
            $this->form = [$raw, (array) $this->application];
        }

        return trim((string) ($this->form[1][$key] ?? ''));
    }

    /** @param array<string, ?string> $fields */
    public function fillFields(array $fields): static
    {
        $long = (array) $this->application;
        foreach (array_intersect_key($fields, self::FIELDS + self::PARTS) as $key => $value) {
            $value = trim((string) $value) === '' ? null : trim((string) $value);
            if (isset(self::COLUMNS[$key])) {
                $this->setAttribute($key, $value === null ? null : mb_substr($value, 0, self::COLUMNS[$key]));
            } else {
                $long[$key] = $value === null ? null : mb_substr($value, 0, self::PARTS[$key] ?? self::TEXT_MAX);
            }
        }
        $this->application = $long;

        return $this;
    }

    /** The number in +966… form, null when what was registered is not a mobile number. */
    public function e164(): ?string
    {
        return PhoneNumbers::toE164($this->phone);
    }
}
