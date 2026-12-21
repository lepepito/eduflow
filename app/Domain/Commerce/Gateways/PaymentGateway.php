<?php

namespace App\Domain\Commerce\Gateways;

use App\Domain\Commerce\Models\Order;

/**
 * Une passerelle de paiement (pattern Strategy). L'application ne connaît que cette interface :
 * brancher CMI, PayPal ou Stripe revient à écrire une autre implémentation.
 */
interface PaymentGateway
{
    /** Adresse de la page où l'apprenant paie. */
    public function checkoutUrl(Order $order): string;

    /** Vérifie l'origine d'une notification et en extrait le résultat ; null si elle n'est pas authentique. */
    public function parseNotification(string $body, string $signature): ?PaymentNotification;
}
