<?php

/**
 * Explicitly unsigned compact-token fixtures for regression tests.
 *
 * These values are test payloads only; the final segment is a marker, not a
 * cryptographic signature. Positive signature-verification tests must use
 * separately generated real keys and signed tokens.
 */
final class TestFixtures
{
    public static function unsignedJwt(array $claims, string $signatureMarker): string
    {
        return self::compactJwt(['alg' => 'none'], $claims, $signatureMarker);
    }

    public static function compactJwt(array $header, array $claims, string $signatureMarker): string
    {
        $encode = function (array $value): string {
            return rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
        };

        return $encode($header) . '.' . $encode($claims) . '.' . $signatureMarker;
    }
}
