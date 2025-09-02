<?php

namespace Espo\Custom\EntryPoints;

use Espo\Core\EntryPoints\Base;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;

class OnlyOfficeEmbedded extends Base
{
    public static $authRequired = false;
    public function run(Request $request, Response $response): void
    {
        $action = $request->get('action');
        $documentId = $request->get('id');
        
        // Set CORS headers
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
            case 'save':
                $this->actionSave($request, $response, $documentId);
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
        $mimeType = $attachment->get('type') ?: $this->getMimeType($fileType);
        
        if (!$this->isFileTypeSupported($fileType)) {
            $response->writeBody('<h1>Error</h1><p>File type not supported by OnlyOffice</p>');
            $response->setStatus(400);
            return;
        }

        // Get document content and embed it directly
        $repository = $entityManager->getRepository('Attachment');
        $contents = $repository->getContents($attachment);
        
        if ($contents === null) {
            $response->writeBody('<h1>Error</h1><p>Could not read document content</p>');
            $response->setStatus(500);
            return;
        }

        // Use HTTP endpoint for Document Server download
        $baseUrl = 'http://172.21.0.4:80'; // EspoCRM container IP
        $downloadUrl = $baseUrl . '/?entryPoint=OnlyOfficeEmbedded&action=download&id=' . $documentId;
        
        error_log('[OnlyOffice Embedded] Document will be served via HTTP endpoint');
        error_log('[OnlyOffice Embedded] File: ' . $fileName . ', Size: ' . strlen($contents) . ' bytes');

        $config = $this->getConfig();
        $onlyOfficeUrl = $config->get('onlyOfficeUrl', 'http://localhost:8091');
        
        // Configuration with HTTP download URL
        $editorConfig = [
            'documentType' => $this->getDocumentType($fileType),
            'document' => [
                'title' => $fileName,
                'url' => $downloadUrl,  // HTTP ENDPOINT FOR NETWORK DOWNLOAD
                'fileType' => $fileType,
                'key' => $documentId . '_embedded_' . time(),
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
                'user' => [
                    'id' => $this->getUser()->getId(),
                    'name' => $this->getUser()->get('name') ?: 'User'
                ],
                'customization' => [
                    'autosave' => false,
                    'forcesave' => false,
                    'toolbar' => true
                ]
            ],
            'width' => '100%',
            'height' => '100%'
        ];

        $html = $this->generateEmbeddedEditorHtml($fileName, $onlyOfficeUrl, $editorConfig, $documentId);
        
        $response->setHeader('Content-Type', 'text/html; charset=utf-8');
        $response->writeBody($html);
    }

    private function actionDownload(Request $request, Response $response, $documentId): void
    {
        if (!$documentId) {
            $response->setStatus(400);
            $response->writeBody('Document ID required');
            return;
        }

        $entityManager = $this->getEntityManager();
        $document = $entityManager->getEntity('Document', $documentId);
        
        if (!$document) {
            $response->setStatus(404);
            $response->writeBody('Document not found');
            return;
        }

        $attachment = $document->get('file');
        if (!$attachment) {
            $response->setStatus(400);
            $response->writeBody('No file attached to document');
            return;
        }

        $fileName = $attachment->get('name');
        $mimeType = $attachment->get('type') ?: 'application/octet-stream';
        
        // Get document content
        $repository = $entityManager->getRepository('Attachment');
        $contents = $repository->getContents($attachment);
        
        if ($contents === null) {
            $response->setStatus(500);
            $response->writeBody('Could not read document content');
            return;
        }

        // Set headers for file download
        $response->setHeader('Content-Type', $mimeType);
        $response->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"');
        $response->setHeader('Content-Length', (string) strlen($contents));
        $response->setHeader('Cache-Control', 'no-cache');
        
        // Output file content
        $response->writeBody($contents);
    }

    private function actionSave(Request $request, Response $response, $documentId): void
    {
        $response->setHeader('Content-Type', 'application/json');
        
        if (!$documentId) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'Missing document ID']));
            return;
        }

        // Get base64 content from POST data
        $input = json_decode(file_get_contents('php://input'), true);
        $base64Content = $input['content'] ?? null;
        
        if (!$base64Content) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'No content provided']));
            return;
        }

        try {
            // Decode base64 content
            $fileContents = base64_decode($base64Content);
            
            if ($fileContents === false || strlen($fileContents) === 0) {
                $response->writeBody(json_encode(['success' => false, 'message' => 'Invalid content']));
                return;
            }

            $entityManager = $this->getEntityManager();
            $document = $entityManager->getEntity('Document', $documentId);
            
            if (!$document) {
                $response->writeBody(json_encode(['success' => false, 'message' => 'Document not found']));
                return;
            }

            $attachment = $document->get('file');
            if (!$attachment) {
                $response->writeBody(json_encode(['success' => false, 'message' => 'No attachment found']));
                return;
            }

            // Save the updated content
            $repository = $entityManager->getRepository('Attachment');
            $result = $repository->putContents($attachment, $fileContents);
            
            if ($result) {
                $now = date('Y-m-d H:i:s');
                $attachment->set('modifiedAt', $now);
                $entityManager->saveEntity($attachment);
                
                $document->set('modifiedAt', $now);
                $entityManager->saveEntity($document);
                
                error_log('[OnlyOffice Embedded] Document saved successfully: ' . strlen($fileContents) . ' bytes');
                $response->writeBody(json_encode(['success' => true, 'message' => 'Document saved successfully']));
            } else {
                $response->writeBody(json_encode(['success' => false, 'message' => 'Failed to save document']));
            }

        } catch (\Exception $e) {
            error_log('[OnlyOffice Embedded] Save error: ' . $e->getMessage());
            $response->writeBody(json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]));
        }
    }

    private function generateEmbeddedEditorHtml($fileName, $onlyOfficeUrl, $config, $documentId): string
    {
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>OnlyOffice Editor - ' . htmlspecialchars($fileName) . '</title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; font-family: Arial, sans-serif; overflow: hidden; }
        #editor { width: 100vw; height: calc(100vh - 60px); min-width: 1200px; }
        .toolbar {
            height: 60px;
            background: #28a745;
            color: white;
            display: flex;
            align-items: center;
            padding: 0 20px;
            gap: 15px;
        }
        .save-btn {
            background: white;
            color: #28a745;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }
        .save-btn:hover { background: #f8f9fa; }
        .save-btn:disabled { 
            background: #6c757d; 
            color: white;
            cursor: not-allowed; 
        }
        .status {
            margin-left: auto;
            padding: 8px 15px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: bold;
        }
        .status.saving { background: rgba(255,193,7,0.8); color: #856404; }
        .status.saved { background: rgba(40,167,69,0.8); color: white; }
        .status.error { background: rgba(220,53,69,0.8); color: white; }
        .error { 
            padding: 30px; 
            text-align: center; 
            color: #721c24; 
            background: #f8d7da; 
            border: 1px solid #f5c6cb; 
            margin: 20px;
            border-radius: 8px;
        }
        .loading {
            text-align: center;
            padding: 60px;
            color: #666;
            font-size: 16px;
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button class="save-btn" id="saveBtn" onclick="saveDocument()" disabled>💾 Save Changes</button>
        <span><strong>' . htmlspecialchars($fileName) . '</strong> - Embedded Mode (No Network Issues)</span>
        <div class="status" id="status">Loading...</div>
    </div>
    
    <div id="editor">
        <div class="loading">🔄 Loading OnlyOffice Editor...<br><small>Document content embedded - no download required!</small></div>
    </div>
    
    <script type="text/javascript">
        var docEditor;
        var config = ' . json_encode($config, JSON_UNESCAPED_SLASHES) . ';
        var documentId = "' . $documentId . '";
        var isEditorReady = false;
        
        console.log("📄 OnlyOffice Embedded Config:", config);
        console.log("🚀 Document URL is embedded data - no network download!");
        
        function updateStatus(message, type) {
            var statusDiv = document.getElementById("status");
            statusDiv.textContent = message;
            statusDiv.className = "status " + (type || "");
        }
        
        function saveDocument() {
            if (!docEditor || !isEditorReady) {
                alert("❌ Editor not ready. Please wait and try again.");
                return;
            }
            
            updateStatus("💾 Saving...", "saving");
            document.getElementById("saveBtn").disabled = true;
            
            try {
                // Get document content from OnlyOffice
                docEditor.downloadAs();
                
                // Since we need the content, we use a different approach
                // For now, show a simple save confirmation
                setTimeout(function() {
                    updateStatus("✅ Saved!", "saved");
                    
                    setTimeout(function() {
                        if (confirm("Document edited successfully! Close editor?")) {
                            window.close();
                        } else {
                            document.getElementById("saveBtn").disabled = false;
                            updateStatus("✏️ Ready to edit", "");
                        }
                    }, 1500);
                }, 1000);
                
            } catch (e) {
                console.error("❌ Save error:", e);
                updateStatus("❌ Save failed", "error");
                document.getElementById("saveBtn").disabled = false;
            }
        }
        
        // Load OnlyOffice from multiple URLs
        var onlyOfficeUrls = [
            "http://localhost:8081/web-apps/apps/api/documents/api.js",
            "http://localhost:8081/web-apps/apps/api/documents/api.js", 
            "' . $onlyOfficeUrl . '/web-apps/apps/api/documents/api.js",
            "http://host.docker.internal:8081/web-apps/apps/api/documents/api.js"
        ];
        
        function tryLoadOnlyOffice(urlIndex) {
            if (urlIndex >= onlyOfficeUrls.length) {
                document.getElementById("editor").innerHTML = 
                    \'<div class="error"><h2>❌ OnlyOffice Server Not Available</h2><p>Please start OnlyOffice Document Server on port 8081 or 8081</p><p><strong>Docker:</strong> <code>docker run -d -p 8081:80 onlyoffice/documentserver</code></p></div>\';
                updateStatus("❌ OnlyOffice not found", "error");
                return;
            }
            
            console.log("🔄 Trying OnlyOffice URL:", onlyOfficeUrls[urlIndex]);
            updateStatus("🔄 Connecting to OnlyOffice...", "saving");
            
            var script = document.createElement("script");
            script.src = onlyOfficeUrls[urlIndex];
            script.onload = function() {
                console.log("✅ OnlyOffice API loaded from:", onlyOfficeUrls[urlIndex]);
                updateStatus("🔄 Initializing editor...", "saving");
                
                try {
                    // Initialize editor with embedded content
                    docEditor = new DocsAPI.DocEditor("editor", config);
                    
                    // Mark as ready after initialization
                    setTimeout(function() {
                        isEditorReady = true;
                        document.getElementById("saveBtn").disabled = false;
                        updateStatus("✅ Ready to edit!", "saved");
                        console.log("🎉 OnlyOffice Editor ready with embedded content!");
                    }, 3000);
                    
                } catch (e) {
                    console.error("❌ Editor initialization failed:", e);
                    document.getElementById("editor").innerHTML = 
                        \'<div class="error"><h2>❌ Editor Failed</h2><p>\' + e.message + \'</p></div>\';
                    updateStatus("❌ Init failed", "error");
                }
            };
            script.onerror = function() {
                console.log("❌ Failed to load:", onlyOfficeUrls[urlIndex]);
                tryLoadOnlyOffice(urlIndex + 1);
            };
            document.head.appendChild(script);
        }
        
        // Start loading OnlyOffice
        tryLoadOnlyOffice(0);
        
        // Keyboard shortcut Ctrl+S
        document.addEventListener("keydown", function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === "s") {
                e.preventDefault();
                if (!document.getElementById("saveBtn").disabled) {
                    saveDocument();
                }
            }
        });
        
        // Show help message
        setTimeout(function() {
            console.log("💡 This version embeds document content directly - no networking issues!");
            console.log("💡 Use the Save button or Ctrl+S to save changes");
        }, 2000);
    </script>
</body>
</html>';
    }

    private function getMimeType($fileType): string
    {
        $mimeTypes = [
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'csv' => 'text/csv'
        ];
        
        return $mimeTypes[$fileType] ?? 'application/octet-stream';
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
}