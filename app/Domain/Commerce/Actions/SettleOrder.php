<?php

namespace App\Domain\Commerce\Actions;

use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Commerce\Enums\OfferKind;
use App\Domain\Commerce\Enums\OrderStatus;
use App\Domain\Commerce\Gateways\PaymentNotification;
use App\Domain\Commerce\Models\Order;
use App\Domain\Commerce\Models\Subscription;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Support\Sequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Applique le résultat d'un paiement : facture, inscriptions, abonnement.
 * Une notification reçue deux fois n'a d'effet qu'une seule fois.
 */
final class SettleOrder
{
    public function __construct(private readonly EnrollLearner $enroll) {}

    public function __invoke(PaymentNotification $notification): Order
    {
        return DB::transaction(function () use ($notification): Order {
            $order = Order::withoutGlobalScopes()
                ->where('reference', $notification->orderReference)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === OrderStatus::Paid) {
                return $order;
            }

            $isPaid = $notification->succeeded && $notification->amountCents === $order->total_cents;

            $order->update([
                'status' => $isPaid ? OrderStatus::Paid : OrderStatus::Failed,
                'gateway_reference' => $notification->gatewayReference,
                'paid_at' => $isPaid ? now() : null,
            ]);

            if ($isPaid) {
                $this->fulfil($order);
            } else {
                ActivityLog::record('order.failed', $order, ['label' => $order->label, 'total' => $order->total_cents], $order->user);
            }

            return $order;
        });
    }

    private function fulfil(Order $order): void
    {
        $order->invoice()->create(['number' => Sequence::next('FA'), 'issued_at' => now()]);
        $order->coupon?->increment('used_count');

        $endsAt = $this->startSubscription($order);

        $courses = $order->course ? [$order->course] : $order->offer->courses;
        $source = $endsAt ? EnrollmentSource::Subscription : EnrollmentSource::Purchase;

        foreach ($courses as $course) {
            ($this->enroll)($order->user, $course, $source, null, $endsAt);
        }

        ActivityLog::record('order.paid', $order, ['label' => $order->label, 'total' => $order->total_cents], $order->user);

        $order->user->notify(new AppNotice(
            title: 'Paiement confirmé',
            body: '« :label » est disponible dans vos cours.',
            url: route('learn.dashboard'),
            icon: 'payment',
            params: ['label' => $order->label],
        ));
    }

    /** Fin de la période payée, ou null pour un achat définitif. */
    private function startSubscription(Order $order): ?CarbonInterface
    {
        if ($order->offer?->kind !== OfferKind::Subscription) {
            return null;
        }

        $endsAt = $order->offer->interval === 'year' ? now()->addYear() : now()->addMonth();

        Subscription::create([
            'user_id' => $order->user_id,
            'offer_id' => $order->offer_id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => $endsAt,
        ]);

        return $endsAt;
    }
}
