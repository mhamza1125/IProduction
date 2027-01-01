<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Core\Models\Stage;
use App\Support\Models\GuardsUsage;
use App\Support\Models\PermissionScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An ordered list of stages for an item that is made. A PTC copies the route
 * when it is created, so later changes only affect new PTCs.
 *
 * @property int $id
 * @property int $item_id
 * @property string $name
 * @property bool $is_default
 * @property bool $is_active
 * @property string|null $notes
 */
class ProductionRoute extends Model implements PermissionScoped
{
    use GuardsUsage, LogsActivity, SoftDeletes;

    protected $table = 'production_routes';

    protected $fillable = ['item_id', 'name', 'is_default', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    /** @return HasMany<RouteStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(RouteStage::class, 'route_id')->orderBy('sequence');
    }

    /** The History card shows to users who may view process flows. */
    public function permissionKey(): string
    {
        return 'routes';
    }

    /** Rate fields of a stage, as named in the History card. */
    public const RATE_LABELS = ['wage_rate' => 'employee rate', 'contractor_rate' => 'contractor rate', 'contractor_commission' => 'commission', 'maker_rate' => 'maker rate'];

    /**
     * Old and new standard rates per stage, keyed "Stage: rate name", for the activity log.
     *
     * @param  Collection<int, RouteStage>  $old  keyed by stage_id
     * @param  Collection<int, RouteStage>  $new  keyed by stage_id
     * @return array{attributes: array<string, string|null>, old: array<string, string|null>}
     */
    public static function rateChanges(Collection $old, Collection $new): array
    {
        $out = ['attributes' => [], 'old' => []];
        $norm = fn ($v) => $v === null || $v === '' ? null : rtrim(rtrim((string) $v, '0'), '.');
        foreach ($old->keys()->merge($new->keys())->unique() as $stageId) {
            $before = $old->get($stageId);
            $after = $new->get($stageId);
            $name = ($after ?? $before)->stage->name ?? (string) $stageId;
            foreach (self::RATE_LABELS as $field => $label) {
                $a = $norm($before?->getAttribute($field));
                $b = $norm($after?->getAttribute($field));
                if ($a !== $b) {
                    $out['attributes'][$name.': '.$label] = $b;
                    $out['old'][$name.': '.$label] = $a;
                }
            }
        }

        return $out;
    }

    /**
     * Rate changes in the history are hidden from users who may not see rates.
     *
     * @return array<string, string>
     */
    public function sensitiveAttributes(): array
    {
        $out = [];
        foreach (Stage::query()->pluck('name') as $stage) {
            foreach (self::RATE_LABELS as $label) {
                $out[$stage.': '.$label] = 'cost.view';
            }
        }

        return $out;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
