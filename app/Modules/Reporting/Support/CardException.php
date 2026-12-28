<?php

namespace App\Modules\Reporting\Support;

use RuntimeException;

/** A card that cannot be made or drawn, with a short code the screen and the row keep (never a name, mark or comment). */
class CardException extends RuntimeException
{
    public const MESSAGES = [
        'no_template' => 'No card layout is set up for this class.',
        'no_enrollment' => 'The pupil is not enrolled in a class for this term.',
        'release_in_progress' => 'The results of this section are being released. Try again in a few minutes.',
        'gd_missing' => 'The PHP gd extension is not installed on this server, so images cannot be placed on the card. Ask the administrator to enable gd. No PDF was made.',
        'asset_changed' => 'A logo or signature changed or went missing after the card was prepared. Prepare the card again.',
        'too_long' => 'The card does not fit on one page even at the smallest font. Fewer subjects or a shorter comment is needed.',
        'term_not_open' => 'Cards are not open for this term. An administrator opens a term for cards.',
        'mixed_versions' => 'This pupil has marks under different versions of the grading scheme, so no overall result can be shown. Ask the head to correct the scheme.',
        'being_made' => 'This card was being made by someone else at that moment. Use Retry failed to check it again.',
        'zip_failed' => 'The cards were made but the zip could not be built. Try again.',
        'access_lost' => 'The person who started this run no longer has access to the class.',
        'render_failed' => 'The PDF could not be drawn.',
    ];

    public function __construct(public readonly string $failureCode)
    {
        parent::__construct(self::MESSAGES[$failureCode] ?? $failureCode);
    }
}
