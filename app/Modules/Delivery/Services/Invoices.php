<?php

namespace App\Modules\Delivery\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Delivery\Models\CreditNote;
use App\Modules\Delivery\Models\DeliveryLine;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Models\InvoiceAllocation;
use App\Modules\Delivery\Models\InvoiceLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Services\OrderProgress;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Regional\Regional;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Invoices (specification, Module 9): created from dispatched delivery lines
 * of one customer and currency; a delivery line is invoiced once; unit price
 * defaults from the order and changing it needs permission; each line may
 * carry an optional tax rate (none by default, e.g. exports).
 *
 * Posting, in the customer's currency: Dr Accounts Receivable (total),
 * Cr Sales (or Sales of Rejected Goods) net of discount, Cr Taxes Payable (tax).
 */
class Invoices
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly OrderProgress $progress,
        private readonly TaxEngine $taxes,
    ) {}

    /**
     * A chosen exchange rate (P8): only for foreign-currency invoices, and a rate other than
     * the table's needs exchange_rates.override. NULL = the table's rate on the date.
     *
     * @param  array<string, mixed>  $header
     */
    private function chosenRate(array $header, string $currency, Carbon $date): ?string
    {
        $rate = $header['exchange_rate'] ?? null;
        if ($rate === null || $rate === '' || $currency === base_currency()) {
            return null;
        }
        if (! is_numeric($rate) || Decimal::compare((string) $rate, '0') <= 0) {
            throw new DocumentException('The exchange rate must be above zero.');
        }
        $table = app(ExchangeRates::class)->rateOn($currency, $date);
        if (($table === null || Decimal::compare((string) $rate, $table) !== 0) && ! auth()->user()?->can('exchange_rates.override')) {
            throw new DocumentException('Choosing an exchange rate needs permission.');
        }

        return Decimal::round((string) $rate, 8);
    }

    /**
     * The line's tax group: as chosen, else the default from the tax rules.
     * Choosing something other than the default needs tax_codes.override.
     *
     * @param  array<string, mixed>  $line
     */
    private function taxGroupFor(array $line, Customer $customer, DeliveryLine $dl, int $i): ?int
    {
        $default = $this->taxes->defaultGroup('sales', $customer->tax_status, $dl->variant->item->tax_category ?? null);
        if (! array_key_exists('tax_group_id', $line)) {
            // Older callers that give a flat rate keep it; otherwise the default applies.
            return ($line['tax_rate'] ?? null) !== null && $line['tax_rate'] !== '' ? null : $default;
        }
        $chosen = $line['tax_group_id'] === null || $line['tax_group_id'] === '' ? null : (int) $line['tax_group_id'];
        if ($chosen !== null && ! TaxGroup::query()->whereKey($chosen)->where('is_active', true)->exists()) {
            throw new DocumentException('Line '.($i + 1).': choose an active tax group.');
        }
        if ($chosen !== $default && ! auth()->user()?->can('tax_codes.override')) {
            throw new DocumentException('Line '.($i + 1).': changing the default tax needs permission.');
        }

        return $chosen;
    }

    /**
     * Dispatched delivery lines of a customer not yet on a live invoice.
     *
     * @return Collection<int, DeliveryLine>
     */
    public function uninvoiced(Customer $customer, ?int $exceptInvoice = null): Collection
    {
        return DeliveryLine::query()->with(['delivery', 'orderLine.order', 'variant.item'])
            ->whereHas('delivery', fn ($q) => $q->where('customer_id', $customer->id)->where('status', 'dispatched'))
            ->whereDoesntHave('invoiceLines', fn ($q) => $q->whereHas('invoice', fn ($i) => $i->where('status', '!=', 'cancelled')->when($exceptInvoice, fn ($i) => $i->whereKeyNot($exceptInvoice))))
            ->orderBy('delivery_id')->orderBy('sort_order')->get();
    }

    /**
     * @param  array<string, mixed>  $header  customer_id, invoice_date, due_date, payment_terms, notes
     *                                        Tax: a line's `tax_group_id` (P7 tax engine; missing = the default from the tax rules,
     *                                        NULL = no tax; changing the default needs tax_codes.override), or the older flat `tax_rate`.
     *                                        `prices_include_tax` in the header means prices already contain the taxes.
     * @param  list<array{delivery_line_id: int, unit_price?: string|null, discount?: string|null, tax_rate?: string|null, tax_group_id?: int|string|null, description?: string|null}>  $lines
     */
    public function save(?Invoice $invoice, array $header, array $lines): Invoice
    {
        if ($invoice && ! $invoice->isDraft()) {
            throw new DocumentException("{$invoice->number} is {$invoice->status} and cannot be edited.");
        }
        if ($lines === []) {
            throw new DocumentException('Choose at least one dispatched delivery line.');
        }
        $customer = Customer::query()->findOrFail($header['customer_id']);

        return Atomic::save(function () use ($invoice, $header, $lines, $customer) {
            $available = $this->uninvoiced($customer, $invoice?->id)->keyBy('id');
            $currency = null;
            $rows = [];

            foreach ($lines as $i => $l) {
                $dl = $available[$l['delivery_line_id']] ?? throw new DocumentException('A chosen delivery line is not dispatched for this customer, or is already invoiced.');
                $currency ??= $dl->delivery->currency_code;
                if ($dl->delivery->currency_code !== $currency) {
                    throw new DocumentException('One invoice is for one currency.');
                }
                $orderPrice = $dl->orderLine->unit_price;
                $price = ($l['unit_price'] ?? '') === '' || $l['unit_price'] === null ? $orderPrice : (string) $l['unit_price'];
                if (Decimal::compare($price, $orderPrice) !== 0 && ! auth()->user()?->can('invoices.override')) {
                    throw new DocumentException('Line '.($i + 1).': changing the order price needs permission.');
                }
                if (Decimal::isNegative($price)) {
                    throw new DocumentException('Prices cannot be negative.');
                }
                $qty = Decimal::sub($dl->quantity, $dl->returned_qty, 4);
                $gross = Decimal::mul($qty, $price);
                $discount = ($l['discount'] ?? '') === '' || $l['discount'] === null ? null : Decimal::round((string) $l['discount']);
                if ($discount !== null && (Decimal::isNegative($discount) || Decimal::compare($discount, $gross) > 0)) {
                    throw new DocumentException('Line '.($i + 1).': the discount must be between 0 and the line amount.');
                }
                $rate = ($l['tax_rate'] ?? '') === '' || $l['tax_rate'] === null ? null : Decimal::round((string) $l['tax_rate']);
                if ($rate !== null && (Decimal::isNegative($rate) || Decimal::compare($rate, '100') > 0)) {
                    throw new DocumentException('Tax rates are between 0 and 100%.');
                }
                $amount = Decimal::sub($gross, $discount ?? '0');
                $groupId = $this->taxGroupFor($l, $customer, $dl, $i);
                if ($groupId !== null) {
                    $rate = null;
                }
                $tax = $rate === null ? '0.00' : (string) Decimal::of($amount)->multipliedBy($rate)->dividedBy('100', 2, RoundingMode::HalfUp);

                $rows[] = [
                    'delivery_line_id' => $dl->id, 'sales_order_line_id' => $dl->sales_order_line_id, 'item_variant_id' => $dl->item_variant_id,
                    'description' => $l['description'] ?? null ?: null, 'quantity' => $qty, 'unit_price' => $price, 'order_price' => $orderPrice,
                    'discount' => $discount, 'tax_rate' => $rate, 'tax_amount' => $tax, 'amount' => $amount, 'sort_order' => $i,
                    'gross' => $gross, 'tax_group_id' => $groupId,
                ];
            }

            // Tax engine lines, calculated together (per-document rounding needs all of them).
            $inclusive = (bool) ($header['prices_include_tax'] ?? false);
            $date = Carbon::parse($header['invoice_date']);
            $engineRows = array_filter($rows, fn ($r) => $r['tax_group_id'] !== null);
            $results = $this->taxes->calculate(array_values(array_map(fn ($r) => ['amount' => $r['amount'], 'codes' => $this->taxes->codes($r['tax_group_id'], $date)], $engineRows)), $inclusive);
            $taxDetail = [];
            foreach (array_keys($engineRows) as $n => $k) {
                $rows[$k]['amount'] = $results[$n]['net'];
                $rows[$k]['tax_amount'] = $results[$n]['tax'];
                $rows[$k]['tax_rate'] = Decimal::round(Decimal::sum(array_map(fn ($t) => $t['rate'], $results[$n]['taxes'])));
                $taxDetail[$k] = $results[$n]['taxes'];
            }

            $invoice ??= new Invoice(['number' => $this->numbers->next('invoice', Carbon::parse($header['invoice_date'])), 'created_by' => auth()->id()]);
            $invoice->fill([
                'customer_id' => $customer->id, 'currency_code' => $currency, 'invoice_date' => $header['invoice_date'],
                'due_date' => ($header['due_date'] ?? null) ?: ($customer->payment_days !== null ? Carbon::parse($header['invoice_date'])->addDays($customer->payment_days)->format('Y-m-d') : null), 'payment_terms' => $header['payment_terms'] ?? null ?: $customer->payment_terms,
                'notes' => $header['notes'] ?? null ?: null, 'prices_include_tax' => $inclusive,
                'exchange_rate' => $this->chosenRate($header, (string) $currency, Carbon::parse($header['invoice_date'])),
            ]);
            if (! $invoice->exists) {
                // The customer's usual delivery terms; changed later under Shipping details.
                $invoice->fill(['incoterm' => $customer->default_incoterm, 'incoterm_place' => $customer->default_incoterm_place, 'port_of_discharge' => $customer->default_port_of_discharge]);
            }
            $invoice->save();
            foreach ($invoice->lines()->get() as $old) {
                $this->taxes->record($old, []);
            }
            $invoice->lines()->delete();
            foreach ($rows as $k => $r) {
                unset($r['gross']);
                $line = $invoice->lines()->create($r);
                $this->taxes->record($line, $taxDetail[$k] ?? []);
            }
            $discounts = Decimal::sum(array_map(fn ($r) => $r['discount'] ?? '0', $rows));
            $tax = Decimal::sum(array_column($rows, 'tax_amount'));
            // Subtotal before tax, so Subtotal − Discount + Tax = Total also with tax-inclusive prices
            // (where the entered amounts already contain the tax). Without inclusive tax it equals the gross.
            $subtotal = Decimal::add(Decimal::sum(array_column($rows, 'amount')), $discounts);
            // Total = net amounts + tax (with inclusive prices this equals the entered amounts).
            $invoice->forceFill(['subtotal' => $subtotal, 'discount_total' => $discounts, 'tax_total' => $tax,
                'total' => Decimal::add(Decimal::sum(array_column($rows, 'amount')), $tax)])->save();

            return $invoice;
        }, retry: $invoice === null);
    }

    /**
     * Shipping and customs details (Incoterm, ports, BL/AWB, FI and GD numbers…).
     * Allowed in any status except cancelled: they often arrive after posting
     * and do not touch the accounts.
     *
     * @param  array<string, mixed>  $details
     */
    public function updateShipping(Invoice $invoice, array $details): Invoice
    {
        if ($invoice->isCancelled()) {
            throw new DocumentException("{$invoice->number} is cancelled.");
        }
        $data = [];
        foreach (Invoice::SHIPPING_FIELDS as $field) {
            $value = $details[$field] ?? null;
            $data[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        // Country pack export fields (e.g. Pakistan's FI and GD numbers): only the pack's keys are kept.
        $data['export_fields'] = Regional::cleanFields(app(Regional::class)->pack()->exportFields(), (array) ($details['export_fields'] ?? []));
        if ($data['incoterm'] !== null && ! isset(Invoice::INCOTERMS[$data['incoterm']])) {
            throw new DocumentException('Choose an Incoterm from the list.');
        }
        $invoice->update($data);

        return $invoice;
    }

    public function post(Invoice $invoice, ?string $overrideReason = null): Invoice
    {
        return $this->workflow->post($invoice, function (Invoice $inv) {
            $lines = $inv->lines()->with(['orderLine.order', 'variant.item'])->get();
            // Lock the delivery lines first, so two drafts posted at once cannot both pass the check below.
            $deliveryLines = DeliveryLine::query()->whereIn('id', $lines->pluck('delivery_line_id')->filter()->all())->lockForUpdate()->get()->keyBy('id');
            // A delivery line is invoiced once, even with two drafts open.
            foreach ($lines as $l) {
                // Goods returned after the draft was saved must not be billed.
                $dl = $deliveryLines->get($l->delivery_line_id);
                if ($dl !== null && Decimal::compare((string) $l->quantity, Decimal::sub((string) $dl->quantity, (string) $dl->returned_qty, 4)) > 0) {
                    throw new DocumentException('Goods on this invoice were returned after it was saved. Save the invoice again to bill what was kept.');
                }
                $taken = InvoiceLine::query()->where('delivery_line_id', $l->delivery_line_id)->where('invoice_id', '!=', $inv->id)
                    ->whereHas('invoice', fn ($q) => $q->whereNotNull('posted_at'))->lockForUpdate()->exists();
                if ($taken) {
                    throw new DocumentException('A delivery line on this invoice is already invoiced.');
                }
            }

            $entry = (new JournalEntry($inv->invoice_date, $inv->currency_code, "{$inv->number} {$inv->customer->name}", $inv))
                ->withRate($inv->exchange_rate === null ? null : (string) $inv->exchange_rate)
                ->debit('accounts_receivable', $inv->total, $inv->customer);
            // Sales by account and by the item's dimension values (P11; else the customer's).
            foreach ($lines->groupBy(fn ($l) => ($l->orderLine->order->sells_rejected_stock ? 'sales_rejected' : 'sales').'|'.($l->variant->item->dimension1_id ?? '').'|'.($l->variant->item->dimension2_id ?? '')) as $key => $group) {
                [$account, $d1, $d2] = explode('|', (string) $key);
                $entry->credit($account, Decimal::sum($group->pluck('amount')));
                if ($d1 !== '' || $d2 !== '') {
                    $entry->dims($d1 === '' ? null : (int) $d1, $d2 === '' ? null : (int) $d2);
                }
            }
            // Older flat-rate lines go to Taxes Payable; tax-engine lines to each code's account.
            $flat = Decimal::sum($lines->whereNull('tax_group_id')->pluck('tax_amount'));
            if (Decimal::compare($flat, '0') > 0) {
                $entry->credit('taxes_payable', $flat);
            }
            foreach ($this->taxes->byAccount($lines->whereNotNull('tax_group_id')) as $accountId => $amount) {
                if (! Decimal::isZero($amount)) {
                    $entry->credit(GlAccount::query()->findOrFail($accountId), $amount);
                }
            }
            $this->journals->post($entry);

            foreach ($lines as $l) {
                $this->progress->invoiced($l->orderLine, $l->quantity);
            }
        }, $overrideReason);
    }

    /** Sets (part of) a credit note or receipt against a posted invoice. */
    public function allocate(Invoice $invoice, Model $source, string $amount, ?Carbon $date = null): InvoiceAllocation
    {
        return DB::transaction(function () use ($invoice, $source, $amount, $date) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if (! $invoice->isPosted()) {
                throw new DocumentException("{$invoice->number} is not posted.");
            }
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $invoice->balance()) > 0) {
                throw new DocumentException("Allocate between 0 and the invoice balance ({$invoice->balance()}).");
            }
            if ($source instanceof CreditNote) {
                // Lock the note too: two invoices locked by two users must not both spend the same credit.
                $source = CreditNote::query()->lockForUpdate()->findOrFail($source->getKey());
                if ($source->customer_id !== $invoice->customer_id || $source->currency_code !== $invoice->currency_code) {
                    throw new DocumentException('The credit note is for another customer or currency.');
                }
                if (Decimal::compare($amount, $source->unallocated()) > 0) {
                    throw new DocumentException("Only {$source->unallocated()} of the credit note is unallocated.");
                }
            }

            return InvoiceAllocation::query()->create([
                'invoice_id' => $invoice->id, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(),
                'allocation_date' => ($date ?? now())->format('Y-m-d'), 'amount' => $amount, 'created_by' => auth()->id(),
            ]);
        });
    }
}
