<?php

namespace App\Support\Profiles;

use App\Support\Documents\Document;
use App\Support\Documents\DocumentCatalog;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;

/** Builds the usual profile row for a document: number, status, amount and a link to its screen. */
final class ProfileRows
{
    /**
     * @return array{title: string, detail: string|null, status: string|null, amount: string|null, url: string|null}
     */
    public static function document(Model $doc, ?string $amount = null, ?string $currency = null, ?string $detail = null): array
    {
        $value = $amount !== null ? $doc->getAttribute($amount) : null;

        return [
            'title' => (string) $doc->getAttribute('number'),
            'detail' => $detail,
            'status' => $doc->getAttribute('status') !== null ? (string) $doc->getAttribute('status') : null,
            'amount' => $value === null ? null : Format::money((string) $value, $currency ? (string) $doc->getAttribute($currency) : base_currency()),
            'url' => $doc instanceof Document ? app(DocumentCatalog::class)->url($doc) : null,
        ];
    }
}
