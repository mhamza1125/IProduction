<?php

namespace App\Models;

use App\Support\Documents\Document;
use App\Support\Housekeeping\RetentionPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * The audit log (Spatie Activitylog) with retention (P17): entries older than
 * the retention period are pruned, except entries about a posted document
 * (invoices, receipts, vouchers… anything implementing Document that was
 * posted): the audit trail of the books is kept for as long as the books.
 */
class Activity extends SpatieActivity
{
    use MassPrunable;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $years = app(RetentionPolicy::class)->activityYears();
        $query = static::query()->where('created_at', '<', now()->subYears(max(1, $years)));
        if ($years === 0) {
            return $query->whereRaw('1 = 0');
        }

        foreach (self::postedDocumentTables() as $class => $table) {
            $query->whereNot(fn (Builder $q) => $q->where('subject_type', $class)->whereExists(
                fn (QueryBuilder $sub) => $sub->select(DB::raw(1))->from($table)
                    ->whereColumn($table.'.id', 'activity_log.subject_id')->whereNotNull($table.'.posted_at'),
            ));
        }

        return $query;
    }

    /**
     * Document classes that appear in the log, with their tables.
     *
     * @return array<string, string>
     */
    public static function postedDocumentTables(): array
    {
        $tables = [];
        foreach (DB::table('activity_log')->whereNotNull('subject_type')->distinct()->pluck('subject_type') as $type) {
            $class = Model::getActualClassNameForMorph((string) $type);
            if (class_exists($class) && is_subclass_of($class, Document::class) && is_subclass_of($class, Model::class)) {
                $tables[(string) $type] = (new $class)->getTable();
            }
        }

        return $tables;
    }
}
