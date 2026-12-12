<?php

namespace App\Support\Documents;

/**
 * Documents whose approval can depend on their amount (X3).
 */
interface HasApprovalAmount
{
    /**
     * The amount that decides the approval levels, in the document's currency.
     *
     * @return array{0: string, 1: string} [amount, currency code]
     */
    public function approvalAmount(): array;
}
