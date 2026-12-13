<?php

namespace App\Support\Printing\Templates;

use Illuminate\Database\Eloquent\Model;

/**
 * A document type that can be printed with a designed template (Y2). Each
 * module describes its own documents: the header fields and line columns a
 * template may show, the record's data, and sample data for the preview.
 *
 * Data shape: heading, number, party (lines of text), fields (key => value),
 * lines (list of key => value), totals (label => value), custom (label => value).
 */
abstract class TemplateType
{
    abstract public function key(): string;

    abstract public function label(): string;

    /** Permission needed to print it (besides what the print route checks). */
    abstract public function permission(): string;

    /** @return array<string, string> header field key => label */
    abstract public function fields(): array;

    /** @return array<string, string> line column key => label */
    abstract public function columns(): array;

    /** @return array{heading: string, number: string, party: list<string>, fields: array<string, string>, lines: list<array<string, string>>, totals: array<string, string>, custom: array<string, string>} */
    abstract public function data(Model $record): array;

    /** @return array{heading: string, number: string, party: list<string>, fields: array<string, string>, lines: list<array<string, string>>, totals: array<string, string>, custom: array<string, string>} */
    abstract public function sample(): array;

    /** @return list<string> columns of a new template */
    public function defaultColumns(): array
    {
        return array_keys($this->columns());
    }

    /** @return list<string> */
    public function defaultFields(): array
    {
        return array_keys($this->fields());
    }

    /** @return list<string> */
    public function defaultSignatures(): array
    {
        return ['Prepared by', 'Approved by', 'Received by'];
    }
}
