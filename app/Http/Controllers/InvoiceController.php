<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    /**
     * Detalle de una factura. InvoicePolicy::view deja verla al dueño, al contable y al
     * administrador; cualquier otro usuario recibe un 403 antes de leer nada más.
     */
    public function show(Invoice $invoice): View
    {
        Gate::authorize('view', $invoice);

        return view('invoices.show', $this->invoiceData($invoice));
    }

    /**
     * La misma factura en PDF (sprint 6, PDF sencillo). Misma autorización y mismos datos que el
     * detalle: el PDF es otra forma de pintar la página, no otra consulta con otras reglas.
     */
    public function pdf(Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);

        return Pdf::loadView('pdf.invoice', $this->invoiceData($invoice))
            ->setPaper('a4')
            ->download('factura-'.Str::slug($invoice->number).'.pdf');
    }

    /**
     * Datos que comparten el detalle y el PDF.
     *
     * @return array{invoice: Invoice, balance: string, isOverdue: bool}
     */
    private function invoiceData(Invoice $invoice): array
    {
        // Mismo cálculo de saldo que el scope overdueInvoices, en una consulta.
        $balance = Invoice::query()
            ->whereKey($invoice->id)
            ->selectSub(Invoice::balanceQuery(), 'balance')
            ->value('balance');

        // El cliente puede estar dado de baja: la factura sigue siendo suya.
        $invoice->load(['user' => fn ($query) => $query->withTrashed(), 'bookings.resources', 'payments']);

        return [
            'invoice' => $invoice,
            'balance' => number_format((float) $balance, 2, '.', ''),
            'isOverdue' => Invoice::query()->whereKey($invoice->id)->overdueInvoices()->exists(),
        ];
    }
}
