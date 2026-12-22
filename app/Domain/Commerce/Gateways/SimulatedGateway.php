<?php

namespace App\Domain\Commerce\Gateways;

use App\Domain\Commerce\Models\Order;
use Illuminate\Support\Str;

/**
 * Passerelle de démonstration : aucune carte n'est demandée, aucun argent ne circule.
 * Elle suit pourtant le vrai protocole : page de paiement séparée, puis notification signée (HMAC).
 */
final class SimulatedGateway implements PaymentGateway
{
    public function __construct(private readonly string $secret) {}

    public function checkoutUrl(Order $order): string
    {
        return route('checkout.simulated', $order);
    }

    public function parseNotification(string $body, string $signature): ?PaymentNotification
    {
        if (! hash_equals($this->sign($body), $signature)) {
            return null;
        }

        $data = json_decode($body, true);

        return new PaymentNotification(
            (string) $data['order'],
            (string) $data['transaction'],
            $data['status'] === 'paid',
            (int) $data['amount'],
        );
    }

    /**
     * Ce que la banque enverrait après le choix fait sur la page de paiement.
     *
     * @return array{0: string, 1: string}
     */
    public function simulateNotification(Order $order, bool $accepted): array
    {
        $body = (string) json_encode([
            'order' => $order->reference,
            'transaction' => 'SIM-'.Str::upper(Str::random(10)),
            'status' => $accepted ? 'paid' : 'refused',
            'amount' => $order->total_cents,
        ]);

        return [$body, $this->sign($body)];
    }

    private function sign(string $body): string
    {
        return hash_hmac('sha256', $body, $this->secret);
    }
}
