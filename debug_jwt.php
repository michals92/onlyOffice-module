<?php

// Include the JWT class
require_once 'src/custom/Espo/Custom/Services/OnlyOfficeJWT.php';

use Espo\Custom\Services\OnlyOfficeJWT;

// Test JWT generation
$secret = 'dQaL7wG903GcvHsbhDDkoDOQX0IdRp9Z';

$testConfig = [
    'documentType' => 'text',
    'document' => [
        'title' => 'test.docx',
        'url' => 'http://localhost/download',
        'fileType' => 'docx',
        'key' => 'test123',
        'permissions' => [
            'edit' => true,
            'download' => true
        ]
    ],
    'editorConfig' => [
        'mode' => 'edit',
        'lang' => 'cs',
        'callbackUrl' => 'http://localhost/callback',
        'user' => [
            'id' => '1',
            'name' => 'Test User'
        ]
    ]
];

echo "Testing JWT Generation:\n";
echo "Secret: " . $secret . "\n";
echo "Config: " . json_encode($testConfig, JSON_PRETTY_PRINT) . "\n\n";

// Generate token
$token = OnlyOfficeJWT::generateToken($testConfig, $secret);
echo "Generated JWT Token:\n" . $token . "\n\n";

// Verify token
$isValid = OnlyOfficeJWT::verifyToken($token, $secret);
echo "Token Valid: " . ($isValid ? 'YES' : 'NO') . "\n\n";

// Decode token
$decoded = OnlyOfficeJWT::decodeToken($token);
echo "Decoded Payload:\n" . json_encode($decoded, JSON_PRETTY_PRINT) . "\n";