<?php

namespace Espo\Custom\EntryPoints;

use Espo\Core\EntryPoints\Base;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;

class OnlyOffice extends Base
{
    public function run(Request $request, Response $response): void
    {
        $action = $request->get('action');
        $documentId = $request->get('id');
        
        switch ($action) {
            case 'edit':
                $this->actionEdit($request, $response, $documentId);
                break;
            case 'download':
                $this->actionDownload($request, $response, $documentId);
                break;
            case 'callback':
                $this->actionCallback($request, $response, $documentId);
                break;
            default:
                $response->setStatus(404);
                $response->writeBody('Invalid action');
        }
    }

    private function actionEdit(Request $request, Response $response, $documentId): void
    {
        if (!$documentId) {
            $response->writeBody('<h1>Error</h1><p>Document ID required</p>');
            $response->setStatus(400);
            return;
        }

        $entityManager = $this->getEntityManager();
        $document = $entityManager->getEntity('Document', $documentId);
        
        if (!$document) {
            $response->writeBody('<h1>Error</h1><p>Document not found</p>');
            $response->setStatus(404);
            return;
        }

        $attachment = $document->get('file');
        if (!$attachment) {
            $response->writeBody('<h1>Error</h1><p>No file attached to document</p>');
            $response->setStatus(400);
            return;
        }

        $fileName = $attachment->get('name');
        $fileType = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        if (!$this->isFileTypeSupported($fileType)) {
            $response->writeBody('<h1>Error</h1><p>File type not supported by OnlyOffice</p>');
            $response->setStatus(400);
            return;
        }

        $config = $this->getConfig();
        $onlyOfficeUrl = $config->get('onlyOfficeUrl', 'http://localhost:8081');
        $siteUrl = $config->get('siteUrl');
        
        // Determine callback URL for OnlyOffice - use host.docker.internal for better Docker compatibility
        $callbackUrl = $this->buildCallbackUrl($config);
        
        // OnlyOffice configuration - try multiple callback approaches
        $editorConfig = [
            'documentType' => $this->getDocumentType($fileType),
            'document' => [
                'title' => $fileName,
                'url' => $callbackUrl['downloadUrl'] . $documentId,
                'fileType' => $fileType,
                'key' => $documentId . '_' . time() . '_' . rand(1000, 9999),
                'permissions' => [
                    'edit' => true,
                    'download' => true,
                    'review' => true,
                    'comment' => true
                ]
            ],
            'editorConfig' => [
                'mode' => 'edit',
                'lang' => 'cs',
                'callbackUrl' => $callbackUrl['callbackUrl'] . $documentId,
                'user' => [
                    'id' => $this->getUser()->getId(),
                    'name' => $this->getUser()->get('name') ?: 'User'
                ],
                'customization' => [
                    'autosave' => true,
                    'forcesave' => true
                ]
            ],
            'width' => '100%',
            'height' => '100%',
            'events' => [
                'onDocumentStateChange' => 'onDocumentStateChange',
                'onError' => 'onError'
            ]
        ];

        $html = $this->generateEditorHtml($fileName, $onlyOfficeUrl, $editorConfig);
        
        $response->setHeader('Content-Type', 'text/html; charset=utf-8');
        $response->writeBody($html);
    }

    private function actionDownload(Request $request, Response $response, $documentId): void
    {
        error_log('[OnlyOffice Download] Request for document ID: ' . $documentId);
        error_log('[OnlyOffice Download] Client IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        
        if (!$documentId) {
            error_log('[OnlyOffice Download] ERROR: No document ID provided');
            $response->setStatus(400);
            return;
        }

        $entityManager = $this->getEntityManager();
        $document = $entityManager->getEntity('Document', $documentId);
        
        if (!$document) {
            error_log('[OnlyOffice Download] ERROR: Document not found: ' . $documentId);
            $response->setStatus(404);
            return;
        }

        $attachment = $document->get('file');
        if (!$attachment) {
            error_log('[OnlyOffice Download] ERROR: No attachment found for document: ' . $documentId);
            $response->setStatus(404);
            return;
        }

        $repository = $entityManager->getRepository('Attachment');
        $contents = $repository->getContents($attachment);
        
        if ($contents === null) {
            error_log('[OnlyOffice Download] ERROR: Could not get attachment contents for: ' . $attachment->getId());
            $response->setStatus(404);
            return;
        }

        error_log('[OnlyOffice Download] ✓ Successfully serving file: ' . $attachment->get('name') . ' (' . strlen($contents) . ' bytes)');
        
        $response->setHeader('Content-Type', $attachment->get('type') ?: 'application/octet-stream');
        $response->setHeader('Content-Disposition', 'attachment; filename="' . $attachment->get('name') . '"');
        $response->setHeader('Content-Length', strlen($contents));
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->writeBody($contents);
    }

    private function actionCallback(Request $request, Response $response, $documentId): void
    {
        // Set CORS headers first to ensure OnlyOffice can communicate
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->setHeader('Content-Type', 'application/json');
        
        // Handle preflight OPTIONS request
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $response->setStatus(200);
            $response->writeBody('');
            return;
        }
        
        // Validate document ID first
        if (!$documentId) {
            error_log('[OnlyOffice Callback] ERROR: Missing document ID');
            $response->setStatus(400);
            $response->writeBody(json_encode(['error' => 1, 'message' => 'Missing document ID']));
            return;
        }

        $jsonPayload = $request->getBodyContents();
        $data = json_decode($jsonPayload, true);
        
        // Enhanced logging for debugging
        error_log('[OnlyOffice Callback] =================================================');
        error_log('[OnlyOffice Callback] Document ID: ' . $documentId);
        error_log('[OnlyOffice Callback] Raw payload: ' . $jsonPayload);
        error_log('[OnlyOffice Callback] Client IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        error_log('[OnlyOffice Callback] Request method: ' . $_SERVER['REQUEST_METHOD']);
        error_log('[OnlyOffice Callback] User agent: ' . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
        
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            error_log('[OnlyOffice Callback] ERROR: Invalid JSON payload - ' . json_last_error_msg());
            $response->setStatus(400);
            $response->writeBody(json_encode(['error' => 1, 'message' => 'Invalid JSON: ' . json_last_error_msg()]));
            return;
        }

        $status = $data['status'] ?? 0;
        $downloadUrl = $data['url'] ?? null;
        $users = $data['users'] ?? [];
        $actions = $data['actions'] ?? [];
        
        error_log('[OnlyOffice Callback] Status: ' . $status . ', URL: ' . $downloadUrl);
        error_log('[OnlyOffice Callback] Users: ' . json_encode($users));
        error_log('[OnlyOffice Callback] Actions: ' . json_encode($actions));
        
        // Status meanings:
        // 0 = not found
        // 1 = document is being edited
        // 2 = document is ready for saving
        // 3 = document saving error  
        // 4 = document is closed with no changes
        // 6 = document is being edited (force save)
        // 7 = error has occurred during force saving or closing
        
        if ($status == 2 || $status == 6) {
            error_log('[OnlyOffice Callback] Document ready for saving (status: ' . $status . ')');
            
            if (!$downloadUrl) {
                error_log('[OnlyOffice Callback] ERROR: Missing download URL');
                $response->setStatus(400);
                $response->writeBody(json_encode(['error' => 1, 'message' => 'Missing download URL']));
                return;
            }
            
            $saveResult = $this->saveDocumentFromOnlyOffice($documentId, $downloadUrl);
            if (!$saveResult['success']) {
                error_log('[OnlyOffice Callback] ERROR: ' . $saveResult['message']);
                $response->writeBody(json_encode(['error' => 1, 'message' => $saveResult['message']]));
                return;
            }
            
            error_log('[OnlyOffice Callback] ✓ Document saved successfully!');
        } elseif ($status == 1) {
            error_log('[OnlyOffice Callback] Document is being edited');
        } elseif ($status == 3) {
            error_log('[OnlyOffice Callback] ⚠️ Document saving error reported by OnlyOffice');
        } elseif ($status == 4) {
            error_log('[OnlyOffice Callback] Document closed with no changes');
        } elseif ($status == 6) {
            error_log('[OnlyOffice Callback] Document force save requested');
        } elseif ($status == 7) {
            error_log('[OnlyOffice Callback] ⚠️ Error during force saving or closing');
        } else {
            error_log('[OnlyOffice Callback] Unknown status: ' . $status);
        }
        
        // Always return success to OnlyOffice
        $response->writeBody(json_encode(['error' => 0]));
        error_log('[OnlyOffice Callback] Response sent: {"error": 0}');
        error_log('[OnlyOffice Callback] =================================================');
    }

    private function generateEditorHtml($fileName, $onlyOfficeUrl, $config): string
    {
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>OnlyOffice Editor - ' . htmlspecialchars($fileName) . '</title>
    <style>
        body { margin: 0; padding: 0; overflow: hidden; font-family: Arial, sans-serif; }
        #editor { width: 100%; height: 100vh; }
        .error { 
            padding: 20px; 
            text-align: center; 
            color: #721c24; 
            background: #f8d7da; 
            border: 1px solid #f5c6cb; 
            margin: 20px;
            border-radius: 4px;
        }
        .loading {
            text-align: center;
            padding: 50px;
            color: #666;
        }
        .debug {
            position: fixed;
            top: 10px;
            right: 10px;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 10px;
            border-radius: 4px;
            font-size: 12px;
            max-width: 300px;
            z-index: 1000;
        }
    </style>
</head>
<body>
    <div id="debug" class="debug" style="display: none;">
        <strong>Debug Info:</strong><br>
        <span id="debugInfo"></span>
    </div>
    
    <div id="editor">
        <div class="loading">Loading OnlyOffice Editor...</div>
    </div>
    
    <script type="text/javascript">
        var docEditor;
        var config = ' . json_encode($config, JSON_UNESCAPED_SLASHES) . ';
        
        function debugLog(message) {
            console.log("[OnlyOffice] " + message);
        }
        
        function onError(event) {
            debugLog("Error: " + JSON.stringify(event));
        }
        
        function onDocumentStateChange(event) {
            debugLog("State changed: " + JSON.stringify(event));
        }
        
        // Debug configuration
        debugLog("Callback URL: " + config.editorConfig.callbackUrl);
        debugLog("Download URL: " + config.document.url);
        
        // Try multiple OnlyOffice URLs
        var onlyOfficeUrls = [
            "' . $onlyOfficeUrl . '/web-apps/apps/api/documents/api.js",
            "http://localhost:8081/web-apps/apps/api/documents/api.js",
            "http://host.docker.internal:8081/web-apps/apps/api/documents/api.js",
            "http://localhost:8081/web-apps/apps/api/documents/api.js"
        ];
        
        function tryLoadOnlyOffice(urlIndex) {
            if (urlIndex >= onlyOfficeUrls.length) {
                document.getElementById("editor").innerHTML = 
                    \'<div class="error">OnlyOffice Document Server is not available.<br>Tried all possible URLs. Please check your Docker configuration.<br><br>Debug info visible in top-right corner.</div>\';
                return;
            }
            
            debugLog("Trying OnlyOffice URL: " + onlyOfficeUrls[urlIndex]);
            
            var script = document.createElement("script");
            script.src = onlyOfficeUrls[urlIndex];
            script.onload = function() {
                try {
                    debugLog("OnlyOffice API loaded successfully");
                    debugLog("Initializing editor with config: " + JSON.stringify(config, null, 2));
                    
                    docEditor = new DocsAPI.DocEditor("editor", config);
                    debugLog("Editor initialized successfully");
                } catch (e) {
                    debugLog("Editor initialization failed: " + e.message);
                    document.getElementById("editor").innerHTML = 
                        \'<div class="error">Failed to initialize OnlyOffice Editor: \' + e.message + \'<br><br>Check debug info in top-right corner.</div>\';
                }
            };
            script.onerror = function() {
                debugLog("Failed to load: " + onlyOfficeUrls[urlIndex]);
                // Try next URL
                tryLoadOnlyOffice(urlIndex + 1);
            };
            document.head.appendChild(script);
        }
        
        // Start trying URLs
        setTimeout(function() {
            tryLoadOnlyOffice(0);
        }, 500);
        
        // Toggle debug info visibility
        document.addEventListener("keydown", function(e) {
            if (e.ctrlKey && e.key === "d") {
                var debug = document.getElementById("debug");
                debug.style.display = debug.style.display === "none" ? "block" : "none";
            }
        });
    </script>
</body>
</html>';
    }

    private function isFileTypeSupported($fileType): bool
    {
        $supportedFormats = [
            'docx', 'doc', 'odt', 'rtf', 'txt', 'pdf',
            'xlsx', 'xls', 'ods', 'csv',
            'pptx', 'ppt', 'odp'
        ];
        
        return in_array($fileType, $supportedFormats);
    }

    private function getDocumentType($fileType): string
    {
        $wordFormats = ['docx', 'doc', 'odt', 'rtf', 'txt', 'pdf'];
        $cellFormats = ['xlsx', 'xls', 'ods', 'csv'];
        $slideFormats = ['pptx', 'ppt', 'odp'];
        
        if (in_array($fileType, $wordFormats)) return 'text';
        if (in_array($fileType, $cellFormats)) return 'spreadsheet';
        if (in_array($fileType, $slideFormats)) return 'presentation';
        
        return 'text';
    }

    private function buildCallbackUrl($config): array
    {
        $siteUrl = $config->get('siteUrl');
        
        // Try different approaches for callback URL based on environment
        if ($siteUrl && $siteUrl !== 'http://localhost' && strpos($siteUrl, '127.0.0.1') === false) {
            // Use configured site URL
            $baseUrl = rtrim($siteUrl, '/');
        } else {
            // Detect local environment - try host.docker.internal first for Docker compatibility
            $serverPort = $_SERVER['SERVER_PORT'] ?? '8081';
            
            if ($this->isDockerEnvironment()) {
                $baseUrl = "http://host.docker.internal:{$serverPort}";
                error_log('[OnlyOffice] Using Docker host URL: ' . $baseUrl);
            } else {
                // Fallback to detected IP
                $serverIP = $this->detectServerIP();
                $baseUrl = "http://{$serverIP}:{$serverPort}";
                error_log('[OnlyOffice] Using detected IP URL: ' . $baseUrl);
            }
        }
        
        return [
            'callbackUrl' => $baseUrl . '/?entryPoint=OnlyOffice&action=callback&id=',
            'downloadUrl' => $baseUrl . '/?entryPoint=OnlyOffice&action=download&id='
        ];
    }

    private function isDockerEnvironment(): bool
    {
        // Check if we're running in a Docker environment
        return file_exists('/.dockerenv') || 
               (isset($_ENV['DOCKER']) && $_ENV['DOCKER'] === 'true') ||
               (isset($_SERVER['SERVER_SOFTWARE']) && strpos($_SERVER['SERVER_SOFTWARE'], 'Docker') !== false);
    }

    private function detectServerIP(): string
    {
        // Try to detect the best IP address for OnlyOffice callbacks
        $possibleIPs = [
            $_SERVER['SERVER_ADDR'] ?? null,
            '172.17.0.1',    // Default Docker bridge gateway
            '192.168.65.1',  // Docker Desktop on Mac
            '10.0.2.2',      // VirtualBox
            'localhost'
        ];
        
        // Return the first non-null IP
        foreach ($possibleIPs as $ip) {
            if ($ip && $ip !== 'localhost') {
                return $ip;
            }
        }
        
        return 'localhost';
    }

    private function saveDocumentFromOnlyOffice(string $documentId, string $downloadUrl): array
    {
        try {
            error_log('[OnlyOffice Save] Attempting download from: ' . $downloadUrl);
            
            // Create HTTP context with proper headers and timeout
            $context = stream_context_create([
                'http' => [
                    'timeout' => 60,
                    'user_agent' => 'EspoCRM OnlyOffice Integration/2.4.2',
                    'method' => 'GET',
                    'header' => [
                        'Accept: application/octet-stream, */*',
                        'Connection: close',
                        'Cache-Control: no-cache'
                    ],
                    'ignore_errors' => true,
                    'follow_location' => true,
                    'max_redirects' => 3
                ]
            ]);
            
            $fileContents = file_get_contents($downloadUrl, false, $context);
            
            if ($fileContents === false) {
                $error = error_get_last();
                return ['success' => false, 'message' => 'Failed to download file: ' . ($error['message'] ?? 'Unknown error')];
            }
            
            if (strlen($fileContents) === 0) {
                return ['success' => false, 'message' => 'Downloaded file is empty'];
            }
            
            error_log('[OnlyOffice Save] Successfully downloaded ' . strlen($fileContents) . ' bytes');
            
            // Get document and validate
            $entityManager = $this->getEntityManager();
            $document = $entityManager->getEntity('Document', $documentId);
            
            if (!$document) {
                return ['success' => false, 'message' => 'Document not found: ' . $documentId];
            }
            
            $attachment = $document->get('file');
            if (!$attachment) {
                return ['success' => false, 'message' => 'No attachment found for document'];
            }
            
            error_log('[OnlyOffice Save] Updating attachment: ' . $attachment->getId());
            
            // Save the new content
            $repository = $entityManager->getRepository('Attachment');
            $result = $repository->putContents($attachment, $fileContents);
            
            if (!$result) {
                return ['success' => false, 'message' => 'Failed to save attachment content'];
            }
            
            // Update timestamps
            $now = date('Y-m-d H:i:s');
            $attachment->set('modifiedAt', $now);
            $entityManager->saveEntity($attachment);
            
            $document->set('modifiedAt', $now);
            $entityManager->saveEntity($document);
            
            return ['success' => true, 'message' => 'Document saved successfully'];
            
        } catch (\Exception $e) {
            error_log('[OnlyOffice Save] EXCEPTION: ' . $e->getMessage());
            error_log('[OnlyOffice Save] Stack trace: ' . $e->getTraceAsString());
            return ['success' => false, 'message' => 'Exception during save: ' . $e->getMessage()];
        }
    }
}