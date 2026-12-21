<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Enums\OfferKind;
use App\Domain\Commerce\Models\Coupon;
use App\Domain\Commerce\Models\Offer;
use App\Domain\Commerce\Models\Order;
use App\Domain\Identity\Models\Institution;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Commandes, packs, abonnements et codes promo (E1). */
class CommerceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Commerce', [
            'orders' => Order::with('user:id,name,email', 'institution:id,name', 'invoice:id,order_id,number', 'coupon:id,code')->latest()->paginate(15)
                ->through(fn (Order $o) => [
                    ...$o->only('reference', 'label', 'total_cents', 'discount_cents', 'status', 'created_at'),
                    'buyer' => $o->user->name,
                    'institution' => $o->institution->name,
                    'invoice' => $o->invoice?->number,
                    'coupon' => $o->coupon?->code,
                ]),
            'offers' => Offer::with('courses:id,title', 'institution:id,name')->orderBy('kind')->orderBy('price_cents')->get()
                ->map(fn (Offer $offer) => [
                    ...$offer->only('id', 'kind', 'title', 'description', 'price_cents', 'interval', 'is_active', 'institution_id'),
                    'institution' => $offer->institution->name,
                    'courses' => $offer->courses->map->only('id', 'title'),
                ]),
            'coupons' => Coupon::with('institution:id,name')->latest()->get()
                ->map(fn (Coupon $coupon) => [...$coupon->only('id', 'code', 'percent_off', 'max_uses', 'used_count', 'expires_at'), 'institution' => $coupon->institution->name, 'is_usable' => $coupon->isUsable()]),
            'institutions' => Institution::orderBy('name')->get(['id', 'name']),
            'courses' => Course::whereNotNull('current_version_id')->where('price_cents', '>', 0)->orderBy('title')->get(['id', 'title', 'institution_id']),
        ]);
    }

    public function storeOffer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'institution_id' => ['required', Rule::exists('institutions', 'id')],
            'kind' => ['required', Rule::enum(OfferKind::class)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'price_cents' => ['required', 'integer', 'min:100'],
            'interval' => ['nullable', 'required_if:kind,subscription', 'in:month,year'],
            'courses' => ['required', 'array', 'min:1'],
            'courses.*' => [Rule::exists('courses', 'id')->where('institution_id', $request->integer('institution_id'))],
        ]);

        DB::transaction(function () use ($data): void {
            $offer = Offer::create([...collect($data)->except('courses')->all(), 'interval' => $data['kind'] === OfferKind::Subscription->value ? $data['interval'] : null]);
            $offer->courses()->attach($data['courses']);
        });

        return back();
    }

    /** Une offre se retire de la vente ; elle reste sur les commandes passées. */
    public function toggleOffer(Offer $offer): RedirectResponse
    {
        $offer->update(['is_active' => ! $offer->is_active]);

        return back();
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);

        Coupon::create($request->validate([
            'institution_id' => ['required', Rule::exists('institutions', 'id')],
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:30', Rule::unique('coupons')->where('institution_id', $request->integer('institution_id'))],
            'percent_off' => ['required', 'integer', 'between:1,100'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]));

        return back();
    }

    public function destroyCoupon(Coupon $coupon): RedirectResponse
    {
        // Un code déjà utilisé reste en base, périmé, pour que les commandes gardent leur remise.
        $coupon->used_count > 0 ? $coupon->update(['expires_at' => now()->subMinute()]) : $coupon->delete();

        return back();
    }
}
