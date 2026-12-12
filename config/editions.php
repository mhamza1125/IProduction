<?php

/*
| Editions: which optional modules an installation runs. Required modules
| (core, people, catalog, inventory, finance, reports, opening) are always on.
| The enabled set comes from the `modules.enabled` setting (NULL = everything);
| the licence (P4) can supply it later. The active edition is the one whose
| list matches the enabled set exactly, otherwise "Custom".
*/

return [
    'trading' => [
        'label' => 'Trading',
        'modules' => ['purchasing', 'sales', 'delivery'],
    ],
    'manufacturing' => [
        'label' => 'Manufacturing',
        'modules' => ['purchasing', 'sales', 'delivery', 'production'],
    ],
    'manufacturing_payroll' => [
        'label' => 'Manufacturing + Payroll',
        'modules' => ['purchasing', 'sales', 'delivery', 'production', 'payroll'],
    ],
];
