<?php

namespace App\Domain\Analytics\Services;

use App\Domain\Commerce\Enums\OrderStatus;
use App\Domain\Commerce\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Revenus encaissés, en centimes. */
final class RevenueReport
{
    /** @return array<string, int> */
    public function summary(): array
    {
        $month = $this->paid()->where('paid_at', '>=', now()->subDays(30));
        $previous = $this->paid()->whereBetween('paid_at', [now()->subDays(60), now()->subDays(30)]);

        return [
            'month' => (int) (clone $month)->sum('total_cents'),
            'previous' => (int) $previous->sum('total_cents'),
            'orders' => (clone $month)->count(),
            'average' => (int) round((float) (clone $month)->avg('total_cents')),
            'total' => (int) $this->paid()->sum('total_cents'),
            'failed' => Order::where('status', OrderStatus::Failed)->where('created_at', '>=', now()->subDays(30))->count(),
        ];
    }

    /** @return list<array{from: string, cents: int}> */
    public function perWeek(int $weeks = 12): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $sums = $this->paid()->where('paid_at', '>=', $start)->get(['paid_at', 'total_cents'])
            ->groupBy(fn (Order $order) => $order->paid_at->startOfWeek()->toDateString())
            ->map(fn (Collection $orders) => $orders->sum('total_cents'));

        return array_map(function (int $week) use ($start, $sums): array {
            $from = $start->addWeeks($week)->toDateString();

            return ['from' => $from, 'cents' => (int) $sums->get($from, 0)];
        }, range(0, $weeks - 1));
    }

    /**
     * Ventes par cours ou offre, de la plus rentable à la moins rentable.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function perItem(): Collection
    {
        return $this->paid()->selectRaw('label, count(*) as sales, sum(total_cents) as cents')
            ->groupBy('label')
            ->orderByDesc('cents')
            ->limit(8)
            ->toBase()
            ->get()
            ->map(fn (object $row) => ['label' => $row->label, 'sales' => (int) $row->sales, 'cents' => (int) $row->cents]);
    }

    /** @return Builder<Order> */
    private function paid(): Builder
    {
        return Order::where('status', OrderStatus::Paid);
    }
}
