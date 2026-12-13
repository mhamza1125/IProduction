<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A custom field definition (Y1). Deactivating hides it and keeps its values.
 *
 * @property int $id
 * @property string $entity
 * @property string $key
 * @property string $label
 * @property string $type
 * @property list<string>|null $options
 * @property bool $is_required
 * @property string|null $default_value
 * @property string|null $help
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $show_in_list
 * @property string|null $permission
 */
class CustomField extends Model
{
    use LogsActivity;

    public const TYPES = [
        'text' => 'Text', 'long_text' => 'Long text', 'number' => 'Whole number', 'decimal' => 'Decimal number',
        'date' => 'Date', 'boolean' => 'Yes / no', 'choice' => 'Single choice', 'multi_choice' => 'Multiple choice',
    ];

    /** Sensitive-data permissions a field can be restricted to. */
    public const PERMISSIONS = ['cost.view' => 'Cost data', 'profit.view' => 'Profit data', 'salary.view' => 'Salaries', 'bank_balance.view' => 'Bank and cash balances'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'is_active' => 'boolean', 'show_in_list' => 'boolean', 'sort_order' => 'integer'];
    }

    public function column(): string
    {
        return match ($this->type) {
            'long_text' => 'value_text',
            'number', 'decimal', 'boolean' => 'value_number',
            'date' => 'value_date',
            default => 'value_string',
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('settings');
    }
}
