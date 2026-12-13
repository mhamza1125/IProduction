<?php

namespace App\Support\Livewire;

/** A list screen whose rows have custom fields (Y1): exported, filtered and shown as columns. */
interface HasCustomFieldList
{
    public function customFieldEntity(): string;
}
