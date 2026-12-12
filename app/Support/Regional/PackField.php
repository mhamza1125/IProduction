<?php

namespace App\Support\Regional;

/**
 * A field a country pack adds to a record: a tax identifier on a company or
 * party (NTN, VAT number…) or an export document field on an invoice.
 * Values are stored as key => value in a JSON column (or a setting).
 */
final readonly class PackField
{
    /**
     * @param  'text'|'date'  $type
     * @param  list<string>  $rules  extra Laravel validation rules (nullable and a length limit are always applied)
     * @param  string|null  $ruleMessage  message shown when a rule in $rules fails
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $help = null,
        public string $type = 'text',
        public array $rules = [],
        public ?string $ruleMessage = null,
        public bool $unique = false,
        public int $maxLength = 60,
        /** Shown on printed documents (the company header, party blocks). */
        public bool $printed = true,
    ) {}
}
