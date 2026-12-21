<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Commerce\Models\Order;
use App\Domain\Commerce\Models\Subscription;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('learn/Orders', [
            'orders' => Order::where('user_id', $request->user()->id)->with('invoice')->latest()->get()->map(fn (Order $order) => [
                ...$order->only('reference', 'label', 'subtotal_cents', 'discount_cents', 'total_cents', 'status', 'created_at', 'paid_at'),
                'invoice' => $order->invoice?->number,
            ]),
            'subscription' => Subscription::where('user_id', $request->user()->id)
                ->where('ends_at', '>', now())
                ->with('offer:id,title,interval')
                ->latest('ends_at')
                ->first()
                ?->only('status', 'ends_at', 'offer'),
        ]);
    }

    /** Facture en PDF (E1). */
    public function invoice(Request $request, Order $order): HttpResponse
    {
        abort_unless($order->user_id === $request->user()->id && $order->invoice !== null, 404);

        return Pdf::loadView('pdf.invoice', ['order' => $order->load('user', 'institution', 'invoice', 'coupon')])
            ->download("{$order->invoice->number}.pdf");
    }
}
