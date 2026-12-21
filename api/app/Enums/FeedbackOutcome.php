<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** نتيجة الاجتماع: مهتم، أحتاج معلومات إضافية، ليس الآن. */
enum FeedbackOutcome: string
{
    use HasLabel;

    case Interested = 'interested';
    case NeedInfo = 'need_info';
    case NotNow = 'not_now';
}
