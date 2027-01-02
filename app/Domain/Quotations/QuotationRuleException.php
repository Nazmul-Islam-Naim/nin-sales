<?php

namespace App\Domain\Quotations;

use App\Domain\Invoices\InvoiceRuleException;

// spec: 030-inbox-and-quotation
/** Extends the invoice rule so the shared order form shows it the same way. */
class QuotationRuleException extends InvoiceRuleException {}
