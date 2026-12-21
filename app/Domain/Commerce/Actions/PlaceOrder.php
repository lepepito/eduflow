<?php

namespace App\Domain\Commerce\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Models\Coupon;
use App\Domain\Commerce\Models\Offer;
use App\Domain\Commerce\Models\Order;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Crée une commande pour un cours, un pack ou un abonnement, avec un coupon éventuel (E1). */
final class PlaceOrder
{
    public function __invoke(User $user, Course|Offer $item, ?string $couponCode = null): Order
    {
        $coupon = $couponCode === null ? null : $this->coupon($couponCode);
        $subtotal = $item->price_cents;
        $discount = $coupon === null ? 0 : (int) round($subtotal * $coupon->percent_off / 100);

        return Order::create([
            'institution_id' => $item->institution_id,
            'user_id' => $user->id,
            'course_id' => $item instanceof Course ? $item->id : null,
            'offer_id' => $item instanceof Offer ? $item->id : null,
            'coupon_id' => $coupon?->id,
            'reference' => (string) Str::uuid(),
            'label' => $item->title,
            'subtotal_cents' => $subtotal,
            'discount_cents' => $discount,
            'total_cents' => $subtotal - $discount,
        ]);
    }

    private function coupon(string $code): Coupon
    {
        $coupon = Coupon::where('code', Str::upper(trim($code)))->first();

        if ($coupon === null || ! $coupon->isUsable()) {
            throw ValidationException::withMessages(['coupon' => 'Ce code de réduction n\'est pas valable.']);
        }

        return $coupon;
    }
}
