<?php

namespace Espo\Custom\EntryPoints;

use Espo\Core\EntryPoints\Base;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Custom\Services\OnlyOfficeJWT;

class OnlyOfficeSimple extends Base
{
    public static $authRequired = false;
    
    public function run(Request $request, Response $response): void
    {
        $action = $request->get('action');
        $documentId = $request->get('id');
        
        // Always set CORS headers for OnlyOffice compatibility
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $response->setStatus(200);
            return;
        }
        
        switch ($action) {
            case 'edit':
                $this->actionEdit($request, $response, $documentId);
                break;
            case 'download':
                $this->actionDownload($request, $response, $documentId);
                break;
            default:
                $response->setStatus(404);
                $response->writeBody('Invalid action - only edit and download supported via EntryPoint');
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

        // Smart URL detection for Docker compatibility
        $baseUrl = $this->getOptimalCallbackUrl();
        
        // OnlyOffice configuration
        $editorConfig = [
            'documentType' => $this->getDocumentType($fileType),
            'document' => [
                'title' => $fileName,
                'url' => $baseUrl . '/?entryPoint=OnlyOfficeSimple&action=download&id=' . $attachment->getId(),
                'fileType' => $fileType,
                'key' => $documentId . '_v' . time(),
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
                'callbackUrl' => $baseUrl . '/api/v1/OnlyOfficeCallback/' . $documentId,
                'user' => [
                    'id' => $this->getUser()->getId(),
                    'name' => $this->getUser()->get('name') ?: 'User'
                ],
                'customization' => [
                    'autosave' => true,
                    'forcesave' => true,
                    'compactToolbar' => false
                ]
            ],
            'width' => '100%',
            'height' => '100%'
        ];

        $config = $this->getConfig();
        $onlyOfficeUrl = $config->get('onlyOfficeUrl', 'http://localhost:8081');
        
        // Add JWT token - OnlyOffice requires it
        $jwtSecret = 'aaRgo08HmKqQvojjgIKfTrbcaCqfug1O'; // OnlyOffice container secret
        if ($jwtSecret) {
            try {
                $token = OnlyOfficeJWT::generateToken($editorConfig, $jwtSecret);
                $editorConfig['token'] = $token;
                error_log('[OnlyOffice Simple] Generated JWT token for document: ' . $documentId);
                error_log('[OnlyOffice Simple] Token length: ' . strlen($token));
            } catch (\Exception $e) {
                error_log('[OnlyOffice Simple] JWT generation failed: ' . $e->getMessage());
            }
        }
        
        $html = $this->generateSimpleEditorHtml($fileName, $onlyOfficeUrl, $editorConfig, $baseUrl);
        
        $response->setHeader('Content-Type', 'text/html; charset=utf-8');
        $response->writeBody($html);
    }

    private function actionDownload(Request $request, Response $response, $id): void
    {
        error_log('[OnlyOffice Download] Request for ID: ' . $id);
        error_log('[OnlyOffice Download] Client IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        
        if (!$id) {
            $response->setStatus(400);
            return;
        }

        $entityManager = $this->getEntityManager();
        
        // Try to get attachment directly first (new approach)
        $attachment = $entityManager->getEntity('Attachment', $id);
        error_log('[OnlyOffice Download] Tried attachment ID: ' . $id . ', result: ' . ($attachment ? 'FOUND' : 'NOT FOUND'));
        
        if (!$attachment) {
            // Fallback: try as Document ID (old approach)
            $document = $entityManager->getEntity('Document', $id);
            error_log('[OnlyOffice Download] Tried document ID: ' . $id . ', result: ' . ($document ? 'FOUND' : 'NOT FOUND'));
            
            if (!$document) {
                error_log('[OnlyOffice Download] ERROR: Neither attachment nor document found: ' . $id);
                $response->setStatus(404);
                return;
            }

            $attachment = $document->get('file');
            if (!$attachment) {
                error_log('[OnlyOffice Download] ERROR: No attachment found for document: ' . $id);
                $response->setStatus(404);
                return;
            }
        }

        error_log('[OnlyOffice Download] Using attachment ID: ' . $attachment->getId() . ', name: ' . $attachment->get('name') . ', size: ' . $attachment->get('size'));
        
        $repository = $entityManager->getRepository('Attachment');
        $contents = $repository->getContents($attachment);
        
        error_log('[OnlyOffice Download] Contents result: ' . ($contents === null ? 'NULL' : 'Length=' . strlen($contents)));
        
        if ($contents === null) {
            error_log('[OnlyOffice Download] ERROR: Could not get attachment contents');
            $response->setStatus(404);
            return;
        }

        // DEBUG: Add debug info to response headers  
        $response->setHeader('X-Debug-AttachmentID', $attachment->getId());
        $response->setHeader('X-Debug-AttachmentName', $attachment->get('name'));
        $response->setHeader('X-Debug-AttachmentSize', $attachment->get('size') ?: '0');
        $response->setHeader('X-Debug-ContentLength', strlen($contents));
        
        error_log('[OnlyOffice Download] ✓ Successfully serving file: ' . $attachment->get('name') . ' (' . strlen($contents) . ' bytes)');
        
        $response->setHeader('Content-Type', $attachment->get('type') ?: 'application/octet-stream');
        $response->setHeader('Content-Disposition', 'attachment; filename="' . $attachment->get('name') . '"');
        $response->setHeader('Content-Length', strlen($contents));
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->writeBody($contents);
    }


    private function generateSimpleEditorHtml($fileName, $onlyOfficeUrl, $config, $baseUrl): string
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
    </style>
</head>
<body>
    <div id="editor">
        <div class="loading">Loading OnlyOffice Editor...</div>
    </div>
    
    <script type="text/javascript">
        var docEditor;
        var config = ' . json_encode($config, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . ';
        
        console.log("OnlyOffice Config:", config);
        console.log("Base URL:", "' . $baseUrl . '");
        console.log("Download URL:", config.document.url);
        console.log("Callback URL:", config.editorConfig.callbackUrl);
        console.log("JWT Token enabled:", !!config.token);
        
        // Try to load OnlyOffice
        var onlyOfficeUrls = [
            "' . $onlyOfficeUrl . '/web-apps/apps/api/documents/api.js",
            "http://localhost:8081/web-apps/apps/api/documents/api.js",
            "http://localhost:8081/web-apps/apps/api/documents/api.js",
            "http://host.docker.internal:8081/web-apps/apps/api/documents/api.js"
        ];
        
        function tryLoadOnlyOffice(urlIndex) {
            if (urlIndex >= onlyOfficeUrls.length) {
                document.getElementById("editor").innerHTML = 
                    \'<div class="error">OnlyOffice Document Server is not available. Please ensure it is running on one of these ports: 8081, 8081</div>\';
                return;
            }
            
            console.log("Trying OnlyOffice URL:", onlyOfficeUrls[urlIndex]);
            
            var script = document.createElement("script");
            script.src = onlyOfficeUrls[urlIndex];
            script.onload = function() {
                console.log("OnlyOffice API loaded from:", onlyOfficeUrls[urlIndex]);
                try {
                    docEditor = new DocsAPI.DocEditor("editor", config);
                    console.log("OnlyOffice Editor initialized successfully");
                } catch (e) {
                    console.error("Failed to initialize OnlyOffice Editor:", e);
                    document.getElementById("editor").innerHTML = 
                        \'<div class="error">Failed to initialize OnlyOffice Editor: \' + e.message + \'</div>\';
                }
            };
            script.onerror = function() {
                console.log("Failed to load OnlyOffice from:", onlyOfficeUrls[urlIndex]);
                tryLoadOnlyOffice(urlIndex + 1);
            };
            document.head.appendChild(script);
        }
        
        // Start loading
        tryLoadOnlyOffice(0);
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
        
        if (in_array($fileType, $wordFormats)) return 'word';
        if (in_array($fileType, $cellFormats)) return 'cell';
        if (in_array($fileType, $slideFormats)) return 'slide';
        
        return 'word';
    }

    private function getOptimalCallbackUrl(): string
    {
        // Use host.docker.internal for inter-container communication
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $port = $_SERVER['SERVER_PORT'] ?? '80';
        
        // For OnlyOffice container to reach EspoCRM container
        $dockerUrl = "{$protocol}://host.docker.internal";
        if ($port !== '80' && $port !== '443') {
            $dockerUrl .= ":{$port}";
        }
        
        error_log('[OnlyOffice Simple] Using Docker host URL: ' . $dockerUrl);
        return $dockerUrl;
    }
}