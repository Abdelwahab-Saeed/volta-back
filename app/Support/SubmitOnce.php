<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Runs a form's save once, however many times the same form is sent (double click, resend after a refresh).
 * The form carries a random `_submission` id (admin/partials/submit-once). The content is part of the key, so going
 * back in the browser and changing the form still saves a new record.
 */
class SubmitOnce
{
    private const REMEMBER_HOURS = 24;

    /** A save that takes longer than this no longer blocks its copies. */
    private const LOCK_SECONDS = 120;

    /** How long a copy waits for the first one, so it never answers before the record exists. */
    private const WAIT_SECONDS = 60;

    public static function run(Request $request, array $content, Closure $save): void
    {
        $submission = $request->input('_submission');

        if (! is_string($submission) || $submission === '') {
            $save();

            return;
        }

        $key = 'submit-once:'.sha1(json_encode([$request->user()?->id, $request->path(), $submission, $content]));

        try {
            Cache::lock($key.':lock', self::LOCK_SECONDS)->block(self::WAIT_SECONDS, function () use ($key, $save) {
                if (Cache::has($key)) {
                    return;
                }

                // Remembered only after it worked, so a failed save can be sent again.
                $save();
                Cache::put($key, true, now()->addHours(self::REMEMBER_HOURS));
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['_submission' => 'ما زال الحفظ السابق قيد التنفيذ، راجع القائمة قبل المحاولة مرة أخرى.']);
        }
    }
}
