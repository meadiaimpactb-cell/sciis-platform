<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — investment instrument of a round or an opportunity. */
enum ListingInstrument: string
{
    use HasLabel;

    case Equity = 'equity';
    case Safe = 'safe';
    case ConvertibleLoan = 'convertible_loan';
    case Murabaha = 'murabaha';
    case RevenueShare = 'revenue_share';
    case Musharaka = 'musharaka';
    case LongLease = 'long_lease';
    case Bot = 'bot';
    case DevelopmentPartnership = 'development_partnership';

    /** Investment type of the investor's profile (taxonomy `investment_types`) this instrument answers to. */
    public function investmentType(): string
    {
        return match ($this) {
            self::Equity, self::Musharaka, self::DevelopmentPartnership => 'equity',
            self::Safe, self::ConvertibleLoan => 'convertible',
            self::Murabaha => 'debt',
            self::RevenueShare => 'revenue_share',
            self::LongLease, self::Bot => 'patient_capital',
        };
    }
}
