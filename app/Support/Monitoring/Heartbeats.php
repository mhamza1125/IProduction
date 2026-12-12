<?php

namespace App\Support\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Last-run records (P18) of things that must keep happening on a self-hosted
 * server: the scheduler (every minute), the queue worker (a small job every
 * five minutes), the nightly backup and the weekly restore check.
 */
class Heartbeats
{
    public const SCHEDULER = 'scheduler';

    public const QUEUE = 'queue';

    public const BACKUP = 'backup';

    public const BACKUP_VERIFY = 'backup_verify';

    public function beat(string $key, string $status = 'ok', ?string $detail = null): void
    {
        try {
            DB::table('system_heartbeats')->upsert(
                [['key' => $key, 'beat_at' => now(), 'status' => $status, 'detail' => $detail === null ? null : mb_substr($detail, 0, 1000)]],
                ['key'], ['beat_at', 'status', 'detail'],
            );
        } catch (Throwable $e) {
            report($e); // never break the job that reports
        }
    }

    /** @return array{at: CarbonImmutable, status: string, detail: string|null}|null */
    public function last(string $key): ?array
    {
        try {
            $row = DB::table('system_heartbeats')->where('key', $key)->first();
        } catch (Throwable) {
            return null;
        }

        return $row === null ? null : ['at' => CarbonImmutable::parse($row->beat_at), 'status' => (string) $row->status, 'detail' => $row->detail];
    }
}
