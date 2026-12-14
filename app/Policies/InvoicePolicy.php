<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool
    {
        return $user->customer_id !== null
            ? $user->customer_id === $invoice->customer_id
            : $user->can('invoices.view');
    }

    public function markPaid(User $user, Invoice $invoice): bool
    {
        return $user->customer_id === null && $user->can('invoices.manage');
    }
}
