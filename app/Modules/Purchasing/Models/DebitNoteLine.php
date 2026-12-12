<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $debit_note_id
 * @property string $description
 * @property string $amount
 * @property int|null $tax_group_id
 * @property string $tax_amount
 */
class DebitNoteLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }
}
