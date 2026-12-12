<?php

use App\Support\Regional\Regional;

if (! function_exists('regional')) {
    /** Regional settings of this installation (currency, formats, country pack). */
    function regional(): Regional
    {
        return app(Regional::class);
    }
}

if (! function_exists('base_currency')) {
    /** ISO 4217 code of the company's base currency (set in Settings › Company). */
    function base_currency(): string
    {
        return app(Regional::class)->baseCurrency();
    }
}
