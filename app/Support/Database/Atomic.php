<?php

namespace App\Support\Database;

use App\Support\Documents\DocumentException;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A save that takes a document number or code, in one transaction that is run
 * again (with a fresh number) when the database still reports a duplicate key
 * or a deadlock: up to 3 attempts, then a plain message instead of a raw error.
 *
 *   return Atomic::save(function () use ($header, $lines) { ...next()... create... });
 *
 * Only those two errors are retried; anything else is thrown at once, so real
 * bugs stay visible. Inside a caller's transaction nothing is retried here (a
 * rolled-back inner part cannot be re-run alone): the outermost save decides.
 *
 * Use it for saves that build everything from their input (draft saves, master
 * records). Pass retry: false when the save edits an existing record (pass
 * `retry: $order === null`): Eloquent marks a saved model clean in memory, so
 * after a rollback a second attempt would skip its changes. Editing takes no new
 * number, so nothing is lost by not retrying it. Not for posting either: posting
 * changes models loaded before the transaction, which a retry would see in their
 * rolled-back state.
 */
final class Atomic
{
    public const ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function save(Closure $callback, bool $retry = true, int $attempts = self::ATTEMPTS): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $callback();
        }
        if (! $retry) {
            return DB::transaction($callback);
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (QueryException $e) {
                if (! self::retryable($e)) {
                    throw $e;
                }
                if ($attempt >= $attempts) {
                    report($e);

                    throw new DocumentException(self::message($e), 0, $e);
                }
            }
        }
    }

    /** A duplicate key, a deadlock or a lock wait timeout: safe to run the whole save again. */
    public static function retryable(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || in_array((int) ($e->errorInfo[1] ?? 0), [1062, 1213, 1205], true)
            || ($e->errorInfo[0] ?? null) === '40001';
    }

    private static function message(QueryException $e): string
    {
        return $e instanceof UniqueConstraintViolationException || (int) ($e->errorInfo[1] ?? 0) === 1062
            ? __('This could not be saved: the number or code is already used. If you typed a code, choose another; otherwise try again.')
            : __('Another user was saving at the same moment, so nothing was saved. Please try again.');
    }
}
