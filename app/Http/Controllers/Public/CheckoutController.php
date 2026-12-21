<?php

namespace App\Http\Controllers\Public;

use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Actions\PlaceOrder;
use App\Domain\Commerce\Actions\SettleOrder;
use App\Domain\Commerce\Enums\OrderStatus;
use App\Domain\Commerce\Gateways\PaymentGateway;
use App\Domain\Commerce\Gateways\SimulatedGateway;
use App\Domain\Commerce\Models\Coupon;
use App\Domain\Commerce\Models\Offer;
use App\Domain\Commerce\Models\Order;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CoursePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CheckoutController extends Controller
{
    public function course(Request $request, Course $course): Response|RedirectResponse
    {
        if ($course->isFree() || $request->user()->isEnrolledIn($course)) {
            return redirect()->route('catalog.show', $course);
        }

        return $this->summary($request, $course, [
            'type' => 'course',
            'id' => $course->id,
            'title' => $course->title,
            'price_cents' => $course->price_cents,
            'courses' => [CoursePresenter::card($course->load(CoursePresenter::WITH))],
        ]);
    }

    public function offer(Request $request, Offer $offer): Response
    {
        abort_unless($offer->is_active, 404);

        return $this->summary($request, $offer, [
            'type' => 'offer',
            'id' => $offer->id,
            'title' => $offer->title,
            'price_cents' => $offer->price_cents,
            'interval' => $offer->interval,
            'courses' => $offer->courses()->with(CoursePresenter::WITH)->get()->map(CoursePresenter::card(...)),
        ]);
    }

    public function place(Request $request, PlaceOrder $place, PaymentGateway $gateway): HttpResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:course,offer'],
            'id' => ['required', 'integer'],
            'coupon' => ['nullable', 'string', 'max:30'],
        ]);

        $item = $data['type'] === 'course' ? Course::findOrFail($data['id']) : Offer::findOrFail($data['id']);
        $order = $place($request->user(), $item, $data['coupon'] ?? null);

        return Inertia::location($gateway->checkoutUrl($order));
    }

    /** Page de la banque simulée. */
    public function simulated(Request $request, Order $order): Response|RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if ($order->status === OrderStatus::Paid) {
            return redirect()->route('learn.orders');
        }

        return Inertia::render('checkout/Simulated', [
            'order' => $order->only('reference', 'label', 'total_cents'),
            'merchant' => $order->institution->name,
        ]);
    }

    /** L'apprenant choisit « accepter » ou « refuser » : la fausse banque envoie sa notification signée. */
    public function simulate(Request $request, Order $order, SimulatedGateway $gateway, SettleOrder $settle): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $accepted = $request->validate(['outcome' => ['required', 'in:accept,refuse']])['outcome'] === 'accept';

        // Même chemin qu'une vraie notification, sans repasser par le réseau.
        $notification = $gateway->parseNotification(...$gateway->simulateNotification($order, $accepted));
        abort_if($notification === null, 500);
        $order = $settle($notification);

        if ($order->status !== OrderStatus::Paid) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Paiement refusé. Aucun montant n\'a été débité.')]);

            return $order->course ? redirect()->route('checkout.course', $order->course) : redirect()->route('checkout.offer', $order->offer_id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Paiement confirmé. Bonne formation !')]);

        return $order->course
            ? redirect()->route('learn.courses.show', $order->course)
            : redirect()->route('learn.courses.index');
    }

    public function webhook(Request $request, PaymentGateway $gateway, SettleOrder $settle): HttpResponse
    {
        $notification = $gateway->parseNotification($request->getContent(), (string) $request->header('X-Signature'));
        abort_if($notification === null, 401);
        $settle($notification);

        return response()->noContent();
    }

    /** @param array<string, mixed> $item */
    private function summary(Request $request, Course|Offer $model, array $item): Response
    {
        $code = Str::upper(trim((string) $request->query('coupon')));
        $coupon = $code === '' ? null : Coupon::where('code', $code)
            ->where('institution_id', $model->institution_id)
            ->first();
        $isUsable = $coupon?->isUsable() ?? false;

        return Inertia::render('checkout/Summary', [
            'item' => $item,
            'coupon' => $code === '' ? null : [
                'code' => $code,
                'percent_off' => $isUsable ? $coupon->percent_off : null,
            ],
        ]);
    }
}
