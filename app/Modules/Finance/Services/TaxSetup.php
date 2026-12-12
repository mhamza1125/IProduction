<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Models\TaxRule;
use App\Support\Regional\Regional;
use Illuminate\Support\Facades\DB;

/**
 * Loads the country pack's default tax codes, groups and rules (P7). Existing
 * codes and groups (matched by code) are left as they are; rules are added only
 * when there are none, so a company's own rules are never replaced.
 */
class TaxSetup
{
    /** @return array{codes: int, groups: int, rules: int} how many were added */
    public function loadPackDefaults(): array
    {
        $data = app(Regional::class)->pack()->taxCodes();
        $added = ['codes' => 0, 'groups' => 0, 'rules' => 0];

        DB::transaction(function () use ($data, &$added) {
            foreach ((array) ($data['codes'] ?? []) as $c) {
                $code = TaxCode::query()->firstOrNew(['code' => $c['code']]);
                if (! $code->exists) {
                    $code->fill(['name' => $c['name'], 'type' => $c['type'], 'rate' => (string) $c['rate'], 'is_compound' => (bool) ($c['compound'] ?? false)])->save();
                    $added['codes']++;
                }
            }
            foreach ((array) ($data['groups'] ?? []) as $g) {
                $group = TaxGroup::query()->firstOrNew(['code' => $g['code']]);
                if (! $group->exists) {
                    $group->fill(['name' => $g['name']])->save();
                    foreach (array_values((array) $g['codes']) as $i => $code) {
                        $group->codes()->attach(TaxCode::query()->where('code', $code)->value('id'), ['sort_order' => $i]);
                    }
                    $added['groups']++;
                }
            }
            if (! TaxRule::query()->exists()) {
                foreach ((array) ($data['rules'] ?? []) as $r) {
                    TaxRule::query()->create(['direction' => $r['direction'], 'party_status' => $r['party_status'] ?? null, 'item_category' => $r['item_category'] ?? null,
                        'tax_group_id' => isset($r['group']) ? TaxGroup::query()->where('code', $r['group'])->value('id') : null]);
                    $added['rules']++;
                }
            }
            activity('settings')->event('updated')->withProperties(['attributes' => $added])->log('Loaded country pack tax codes');
        });

        return $added;
    }
}
