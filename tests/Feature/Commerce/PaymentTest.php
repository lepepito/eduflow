<?php

use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Actions\PlaceOrder;
use App\Domain\Commerce\Actions\SettleOrder;
use App\Domain\Commerce\Enums\OrderStatus;
use App\Domain\Commerce\Gateways\SimulatedGateway;
use App\Domain\Commerce\Models\Coupon;
use App\Domain\Commerce\Models\Offer;
use App\Domain\Commerce\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create(['price_cents' => 49000]);
    $this->learner = member($this->course);
    $this->gateway = app(SimulatedGateway::class);
});

function pay(Order $order, bool $accepted = true): Order
{
    $gateway = app(SimulatedGateway::class);

    return app(SettleOrder::class)($gateway->parseNotification(...$gateway->simulateNotification($order, $accepted)));
}

it('inscrit l\'apprenant et émet une facture une fois le paiement confirmé', function () {
    $order = pay(app(PlaceOrder::class)($this->learner, $this->course));

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->invoice->number)->toBe('FA-'.now()->year.'-000001')
        ->and($this->learner->enrollments()->sole()->source)->toBe(EnrollmentSource::Purchase);
});

it('n\'applique qu\'une fois une notification reçue deux fois', function () {
    $order = app(PlaceOrder::class)($this->learner, $this->course);
    $notification = $this->gateway->parseNotification(...$this->gateway->simulateNotification($order, true));

    app(SettleOrder::class)($notification);
    app(SettleOrder::class)($notification);

    expect($order->invoice()->count())->toBe(1)
        ->and($this->learner->notifications()->count())->toBe(1);
});

it('n\'ouvre pas le cours si le paiement est refusé', function () {
    $order = pay(app(PlaceOrder::class)($this->learner, $this->course), accepted: false);

    expect($order->status)->toBe(OrderStatus::Failed)
        ->and($this->learner->enrollments()->count())->toBe(0);
});

it('rejette une notification dont la signature est fausse', function () {
    $order = app(PlaceOrder::class)($this->learner, $this->course);
    [$body, $signature] = $this->gateway->simulateNotification($order, false);

    expect($this->gateway->parseNotification(str_replace('refused', 'paid', $body), $signature))->toBeNull();
});

it('applique un coupon et refuse celui qui est épuisé', function () {
    $coupon = Coupon::create(['institution_id' => $this->course->institution_id, 'code' => 'RENTREE', 'percent_off' => 20, 'max_uses' => 1]);

    $order = pay(app(PlaceOrder::class)($this->learner, $this->course, 'rentree'));

    expect($order->total_cents)->toBe(39200)
        ->and($coupon->fresh()->used_count)->toBe(1)
        ->and(fn () => app(PlaceOrder::class)(User::factory()->create(), $this->course, 'RENTREE'))->toThrow(ValidationException::class);
});

it('donne accès aux cours d\'un abonnement jusqu\'à la fin de la période', function () {
    $offer = Offer::create(['institution_id' => $this->course->institution_id, 'kind' => 'subscription', 'title' => 'Pass mensuel', 'price_cents' => 19900, 'interval' => 'month']);
    $offer->courses()->attach($this->course);

    pay(app(PlaceOrder::class)($this->learner, $offer));
    expect($this->learner->isEnrolledIn($this->course))->toBeTrue();

    $this->travel(32)->days();
    expect($this->learner->isEnrolledIn($this->course))->toBeFalse();
});
