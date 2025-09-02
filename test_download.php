<?php
// Simple test for download URL
$testDocumentId = 'test123';
$baseUrl = 'http://172.18.0.3';
$downloadUrl = $baseUrl . '/?entryPoint=OnlyOfficeSimple&action=download&id=' . $testDocumentId;

echo "Testing download URL: " . $downloadUrl . "\n";

// Test from OnlyOffice container perspective
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $downloadUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_HEADER, true);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: " . $httpCode . "\n";
if ($error) {
    echo "CURL Error: " . $error . "\n";
}
echo "Response:\n" . $response . "\n";
?>