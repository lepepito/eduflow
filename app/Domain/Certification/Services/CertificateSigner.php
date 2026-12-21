<?php

namespace App\Domain\Certification\Services;

/**
 * Signe les certificats en Ed25519 (E2, recette n°4).
 *
 * La clé privée ne quitte jamais les secrets du serveur. Modifier un certificat, même
 * directement en base, rend sa signature invalide.
 */
final class CertificateSigner
{
    private readonly string $secretKey;

    private readonly string $publicKey;

    public function __construct(string $seed)
    {
        $pair = sodium_crypto_sign_seed_keypair($seed);
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->publicKey = sodium_crypto_sign_publickey($pair);
    }

    /** Dérive la clé de signature d'un secret du serveur. */
    public static function fromSecret(string $secret): self
    {
        return new self(hash_hkdf('sha256', $secret, SODIUM_CRYPTO_SIGN_SEEDBYTES, 'eduflow-certificates'));
    }

    /**
     * Forme canonique : clés triées et encodage fixe, pour que les mêmes données
     * donnent toujours exactement le même texte à signer.
     *
     * @param  array<string, string>  $data
     */
    public function canonical(array $data): string
    {
        ksort($data);

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function sign(string $payload): string
    {
        return base64_encode(sodium_crypto_sign_detached($payload, $this->secretKey));
    }

    public function verify(string $payload, string $signature): bool
    {
        $raw = base64_decode($signature, true);

        return $raw !== false
            && strlen($raw) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($raw, $payload, $this->publicKey);
    }

    public function publicKey(): string
    {
        return base64_encode($this->publicKey);
    }
}
