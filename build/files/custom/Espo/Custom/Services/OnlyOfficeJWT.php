<?php

namespace Espo\Custom\Services;

class OnlyOfficeJWT
{
    /**
     * Generate JWT token for OnlyOffice
     */
    public static function generateToken(array $payload, string $secret): string
    {
        // JWT Header
        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT'
        ];
        
        // Encode Header
        $headerEncoded = self::base64UrlEncode(json_encode($header));
        
        // Encode Payload
        $payloadEncoded = self::base64UrlEncode(json_encode($payload));
        
        // Create Signature
        $signature = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $secret, true);
        $signatureEncoded = self::base64UrlEncode($signature);
        
        // Create JWT
        return $headerEncoded . '.' . $payloadEncoded . '.' . $signatureEncoded;
    }
    
    /**
     * Base64 URL-safe encoding
     */
    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    /**
     * Verify JWT token
     */
    public static function verifyToken(string $token, string $secret): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }
        
        list($headerEncoded, $payloadEncoded, $signatureEncoded) = $parts;
        
        // Recreate signature
        $signature = hash_hmac('sha256', $headerEncoded . '.' . $payloadEncoded, $secret, true);
        $expectedSignature = self::base64UrlEncode($signature);
        
        return hash_equals($expectedSignature, $signatureEncoded);
    }
    
    /**
     * Decode JWT payload
     */
    public static function decodeToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        
        $payload = base64_decode(strtr($parts[1], '-_', '+/'));
        return json_decode($payload, true);
    }
}