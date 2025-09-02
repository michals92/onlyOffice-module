<?php

namespace Espo\Custom\Controllers;

use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Controllers\Base;
use Espo\Custom\Services\OnlyOfficeJWT;

class OnlyOfficeCallback extends Base
{
    public static $authRequired = false;
    
    public function postActionIndex(Request $request, Response $response): array
    {
        $documentId = $request->getRouteParam('id');
        
        // Set CORS headers
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->setHeader('Content-Type', 'application/json');
        
        // Verify JWT token - OnlyOffice requires it
        $config = $this->getConfig();
        $jwtSecret = 'aaRgo08HmKqQvojjgIKfTrbcaCqfug1O'; // OnlyOffice container secret
        
        if ($jwtSecret) {
            $authHeader = $request->getHeader('Authorization');
            if ($authHeader && strpos($authHeader, 'Bearer ') === 0) {
                $token = substr($authHeader, 7);
                if (!OnlyOfficeJWT::verifyToken($token, $jwtSecret)) {
                    error_log('[OnlyOffice Callback] ERROR: Invalid JWT token');
                    $response->setStatus(403);
                    return ['error' => 'Invalid token'];
                }
                // Decode token to get the actual payload
                $data = OnlyOfficeJWT::decodeToken($token);
            } else {
                // If JWT is enabled but no token provided, try to get data from body
                $data = $request->getParsedBody();
                
                // Check if token is in the body
                if (isset($data['token'])) {
                    $token = $data['token'];
                    if (!OnlyOfficeJWT::verifyToken($token, $jwtSecret)) {
                        error_log('[OnlyOffice Callback] ERROR: Invalid JWT token in body');
                        $response->setStatus(403);
                        return ['error' => 'Invalid token'];
                    }
                    // Decode the payload from token
                    $tokenData = OnlyOfficeJWT::decodeToken($token);
                    if ($tokenData) {
                        $data = $tokenData;
                    }
                }
            }
        } else {
            $data = $request->getParsedBody();
        }
        
        // Convert stdClass to array if needed
        if (is_object($data)) {
            $data = json_decode(json_encode($data), true);
        }
        
        error_log('[OnlyOffice Callback] =================================================');
        error_log('[OnlyOffice Callback] Document ID: ' . $documentId);
        error_log('[OnlyOffice Callback] Data: ' . json_encode($data));
        
        if (!$data) {
            error_log('[OnlyOffice Callback] ERROR: Invalid JSON');
            return ['error' => 0]; // Return success anyway
        }

        $status = $data['status'] ?? 0;
        $downloadUrl = $data['url'] ?? null;
        
        error_log('[OnlyOffice Callback] Status: ' . $status);
        error_log('[OnlyOffice Callback] Download URL: ' . $downloadUrl);
        
        // Status meanings:
        // 0 - Document is being edited
        // 1 - Document is being edited, but currently saving
        // 2 - Document is ready for saving (closed by all users)
        // 3 - Document save error occurred
        // 4 - Document is closed with no changes
        // 6 - Document is being edited, but saving has failed
        // 7 - Error occurred during document force saving or closing
        
        if ($status == 2 || $status == 3) {
            // Document ready for saving or error - try to save
            if ($downloadUrl) {
                try {
                    $this->saveDocumentFromUrl($documentId, $downloadUrl);
                    error_log('[OnlyOffice Callback] ✓ Document saved successfully');
                } catch (\Exception $e) {
                    error_log('[OnlyOffice Callback] ERROR saving document: ' . $e->getMessage());
                    return ['error' => 1];
                }
            } else {
                error_log('[OnlyOffice Callback] WARNING: No download URL provided for saving');
            }
        }
        
        error_log('[OnlyOffice Callback] =================================================');
        
        // Always return success to OnlyOffice
        return ['error' => 0];
    }

    public function optionsActionIndex(Request $request, Response $response): array
    {
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->setStatus(200);
        return [];
    }

    private function saveDocumentFromUrl($documentId, $downloadUrl): void
    {
        error_log('[OnlyOffice Save] Attempting to download from: ' . $downloadUrl);
        
        // Download the updated document
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $downloadUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'EspoCRM OnlyOffice Module');
        
        $fileContents = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new \Exception('CURL Error: ' . $error);
        }
        
        if ($httpCode !== 200) {
            throw new \Exception('HTTP Error: ' . $httpCode);
        }
        
        if (!$fileContents) {
            throw new \Exception('Empty response from OnlyOffice');
        }
        
        error_log('[OnlyOffice Save] Downloaded ' . strlen($fileContents) . ' bytes');
        
        // Get document entity
        $entityManager = $this->getEntityManager();
        $document = $entityManager->getEntity('Document', $documentId);
        
        if (!$document) {
            throw new \Exception('Document not found: ' . $documentId);
        }
        
        $attachment = $document->get('file');
        if (!$attachment) {
            throw new \Exception('No attachment found for document: ' . $documentId);
        }
        
        // Update the attachment with new content
        $repository = $entityManager->getRepository('Attachment');
        $repository->updateContents($attachment, $fileContents);
        
        error_log('[OnlyOffice Save] ✓ Document content updated successfully');
    }
}