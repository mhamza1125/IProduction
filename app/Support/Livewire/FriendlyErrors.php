<?php

namespace App\Support\Livewire;

use App\Support\Documents\DocumentException;
use Closure;
use Illuminate\Database\QueryException;
use Livewire\Component;
use Throwable;

use function Livewire\on;

/**
 * Last line of defence for actions on any screen: an error the action did not
 * handle itself is shown as a message on the same screen instead of a server
 * error page, so the user keeps what they typed.
 *
 *  - DocumentException (a business rule: "not enough stock", "period locked"…):
 *    its message, as an error toast.
 *  - A database error (a value too long or too large, a duplicate, a record in
 *    use): a plain explanation; it is still reported to the log, since it means
 *    a check is missing in the code.
 *
 * Anything else is left to Laravel (it is a bug and must show as one).
 */
class FriendlyErrors
{
    /** The last error handled here (tests use it to tell handled business errors from bugs). */
    public static ?Throwable $last = null;

    public static function register(): void
    {
        on('exception', function (Component $component, Throwable $e, Closure $stopPropagation) {
            $message = self::messageFor($e);
            if ($message === null) {
                return;
            }
            self::$last = $e;
            if (! $e instanceof DocumentException) {
                report($e);
            }
            $component->dispatch('toast', type: 'error', message: $message);
            $stopPropagation();
        });
    }

    public static function messageFor(Throwable $e): ?string
    {
        if ($e instanceof DocumentException) {
            return $e->getMessage();
        }
        if (! $e instanceof QueryException) {
            return null;
        }

        return match ((int) ($e->errorInfo[1] ?? 0)) {
            1406 => 'This could not be saved: a text is longer than its field allows. Shorten it and try again.',
            1264, 1690 => 'This could not be saved: a number is larger than its field allows. Check the amounts and quantities.',
            1062 => 'This could not be saved: a record with the same code or number already exists.',
            1213, 1205 => 'Another user was saving at the same moment, so nothing was saved. Please try again.',
            1451 => 'This cannot be removed: other records use it. Deactivate it instead.',
            1452 => 'This could not be saved: a selected record no longer exists. Reload the page and choose again.',
            1366, 1292 => 'This could not be saved: a value is in the wrong format. Check dates and numbers.',
            1048 => 'This could not be saved: a required value is missing.',
            default => 'This could not be saved because of a database error. It was logged for the administrator; check the entries and try again.',
        };
    }
}
