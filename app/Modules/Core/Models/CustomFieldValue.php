<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $custom_field_id
 * @property string $entity_type
 * @property int $entity_id
 * @property string|null $value_string
 * @property string|null $value_text
 * @property string|null $value_number
 * @property Carbon|null $value_date
 * @property-read CustomField $field
 */
class CustomFieldValue extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value_date' => 'date', 'value_number' => 'decimal:6'];
    }

    /** @return BelongsTo<CustomField, $this> */
    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }
}
