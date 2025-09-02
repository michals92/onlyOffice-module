<?php

namespace Espo\Custom\EntryPoints;

use Espo\Core\EntryPoints\Base;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;

class OnlyOfficeNoCallback extends Base
{
    public function run(Request $request, Response $response): void
    {
        $action = $request->get('action');
        $documentId = $request->get('id');
        
        // Always set CORS headers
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
        
        if (!$this->isFileTypeSupported($fileType)) {
            $response->writeBody('<h1>Error</h1><p>File type not supported by OnlyOffice</p>');
            $response->setStatus(400);
            return;
        }

        $config = $this->getConfig();
        $onlyOfficeUrl = $config->get('onlyOfficeUrl', 'http://localhost:8081');
        
        // No callback URL - we'll handle saves manually
        $baseUrl = $this->getBaseUrl();
        
        $editorConfig = [
            'documentType' => $this->getDocumentType($fileType),
            'document' => [
                'title' => $fileName,
                'url' => $baseUrl . '/?entryPoint=OnlyOfficeNoCallback&action=download&id=' . $documentId,
                'fileType' => $fileType,
                'key' => $documentId . '_' . time(),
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
                    'autosave' => false,  // Disable auto-save since callbacks don't work
                    'forcesave' => false,
                    'toolbar' => true,
                    'header' => true
                ]
            ],
            'width' => '100%',
            'height' => '100%'
        ];

        $html = $this->generateNoCallbackEditorHtml($fileName, $onlyOfficeUrl, $editorConfig, $documentId);
        
        $response->setHeader('Content-Type', 'text/html; charset=utf-8');
        $response->writeBody($html);
    }

    private function actionDownload(Request $request, Response $response, $documentId): void
    {
        if (!$documentId) {
            $response->setStatus(400);
            return;
        }

        $entityManager = $this->getEntityManager();
        $document = $entityManager->getEntity('Document', $documentId);
        
        if (!$document) {
            $response->setStatus(404);
            return;
        }

        $attachment = $document->get('file');
        if (!$attachment) {
            $response->setStatus(404);
            return;
        }

        $repository = $entityManager->getRepository('Attachment');
        $contents = $repository->getContents($attachment);
        
        if ($contents === null) {
            $response->setStatus(404);
            return;
        }

        $response->setHeader('Content-Type', $attachment->get('type') ?: 'application/octet-stream');
        $response->setHeader('Content-Disposition', 'attachment; filename="' . $attachment->get('name') . '"');
        $response->setHeader('Content-Length', strlen($contents));
        $response->setHeader('Access-Control-Allow-Origin', '*');
        $response->writeBody($contents);
    }

    private function actionSave(Request $request, Response $response, $documentId): void
    {
        $response->setHeader('Content-Type', 'application/json');
        
        if (!$documentId) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'Missing document ID']));
            return;
        }

        // Get the uploaded file from the request
        $uploadedFiles = $_FILES;
        if (empty($uploadedFiles) || !isset($uploadedFiles['file'])) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'No file uploaded']));
            return;
        }

        $uploadedFile = $uploadedFiles['file'];
        if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'File upload error']));
            return;
        }

        try {
            $fileContents = file_get_contents($uploadedFile['tmp_name']);
            
            if ($fileContents === false || strlen($fileContents) === 0) {
                $response->writeBody(json_encode(['success' => false, 'message' => 'Empty file']));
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

            $repository = $entityManager->getRepository('Attachment');
            $result = $repository->putContents($attachment, $fileContents);
            
            if ($result) {
                $now = date('Y-m-d H:i:s');
                $attachment->set('modifiedAt', $now);
                $entityManager->saveEntity($attachment);
                
                $document->set('modifiedAt', $now);
                $entityManager->saveEntity($document);
                
                $response->writeBody(json_encode(['success' => true, 'message' => 'Document saved successfully']));
            } else {
                $response->writeBody(json_encode(['success' => false, 'message' => 'Failed to save document']));
            }

        } catch (\Exception $e) {
            $response->writeBody(json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]));
        }
    }

    private function generateNoCallbackEditorHtml($fileName, $onlyOfficeUrl, $config, $documentId): string
    {
        return '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>OnlyOffice Editor - ' . htmlspecialchars($fileName) . '</title>
    <style>
        body { margin: 0; padding: 0; font-family: Arial, sans-serif; }
        #editor { width: 100%; height: calc(100vh - 50px); }
        .toolbar {
            height: 50px;
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            align-items: center;
            padding: 0 20px;
            gap: 10px;
        }
        .save-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
        }
        .save-btn:hover { background: #218838; }
        .save-btn:disabled { 
            background: #6c757d; 
            cursor: not-allowed; 
        }
        .status {
            margin-left: auto;
            padding: 5px 10px;
            border-radius: 3px;
            font-size: 12px;
        }
        .status.saving { background: #fff3cd; color: #856404; }
        .status.saved { background: #d4edda; color: #155724; }
        .status.error { background: #f8d7da; color: #721c24; }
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
    <div class="toolbar">
        <button class="save-btn" id="saveBtn" onclick="manualSave()" disabled>💾 Save Document</button>
        <span>Document: <strong>' . htmlspecialchars($fileName) . '</strong></span>
        <div class="status" id="status">Loading...</div>
    </div>
    
    <div id="editor">
        <div class="loading">Loading OnlyOffice Editor...</div>
    </div>
    
    <script type="text/javascript">
        var docEditor;
        var config = ' . json_encode($config, JSON_UNESCAPED_SLASHES) . ';
        var documentId = "' . $documentId . '";
        var isDocumentReady = false;
        
        console.log("OnlyOffice Config (No Callback):", config);
        
        function updateStatus(message, type) {
            var statusDiv = document.getElementById("status");
            statusDiv.textContent = message;
            statusDiv.className = "status " + (type || "");
        }
        
        function enableSaveButton() {
            var saveBtn = document.getElementById("saveBtn");
            saveBtn.disabled = false;
            updateStatus("Ready to edit", "");
        }
        
        function disableSaveButton() {
            var saveBtn = document.getElementById("saveBtn");
            saveBtn.disabled = true;
        }
        
        function manualSave() {
            if (!docEditor || !isDocumentReady) {
                alert("Editor not ready. Please wait and try again.");
                return;
            }
            
            updateStatus("Saving...", "saving");
            disableSaveButton();
            
            try {
                // Use OnlyOffice API to get document data
                docEditor.downloadAs("document." + config.document.fileType);
                
                // Since we can\'t intercept the download, show instructions
                updateStatus("Download started - please upload the saved file manually", "saved");
                
                setTimeout(function() {
                    if (confirm("Have you downloaded the updated file? Click OK to upload it back to save changes.")) {
                        showFileUploadDialog();
                    } else {
                        enableSaveButton();
                        updateStatus("Save cancelled", "error");
                    }
                }, 2000);
                
            } catch (e) {
                console.error("Save error:", e);
                updateStatus("Save failed: " + e.message, "error");
                enableSaveButton();
            }
        }
        
        function showFileUploadDialog() {
            var input = document.createElement("input");
            input.type = "file";
            input.accept = "." + config.document.fileType;
            input.onchange = function(e) {
                var file = e.target.files[0];
                if (file) {
                    uploadFile(file);
                } else {
                    enableSaveButton();
                    updateStatus("No file selected", "error");
                }
            };
            input.click();
        }
        
        function uploadFile(file) {
            updateStatus("Uploading changes...", "saving");
            
            var formData = new FormData();
            formData.append("file", file);
            
            fetch(window.location.origin + "/?entryPoint=OnlyOfficeNoCallback&action=save&id=" + documentId, {
                method: "POST",
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateStatus("Document saved successfully!", "saved");
                    setTimeout(function() {
                        if (confirm("Document saved! Close editor and return to EspoCRM?")) {
                            window.close();
                        } else {
                            enableSaveButton();
                            updateStatus("Ready to edit", "");
                        }
                    }, 1500);
                } else {
                    updateStatus("Save failed: " + data.message, "error");
                    enableSaveButton();
                }
            })
            .catch(error => {
                console.error("Upload error:", error);
                updateStatus("Upload failed: " + error.message, "error");
                enableSaveButton();
            });
        }
        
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
                    \'<div class="error"><h2>OnlyOffice Document Server Not Found</h2><p>Please ensure OnlyOffice is running on port 8081 or 8081</p></div>\';
                updateStatus("OnlyOffice server not found", "error");
                return;
            }
            
            console.log("Trying OnlyOffice URL:", onlyOfficeUrls[urlIndex]);
            
            var script = document.createElement("script");
            script.src = onlyOfficeUrls[urlIndex];
            script.onload = function() {
                console.log("OnlyOffice API loaded from:", onlyOfficeUrls[urlIndex]);
                try {
                    updateStatus("Initializing editor...", "saving");
                    
                    // Override config to remove callback
                    var noCallbackConfig = JSON.parse(JSON.stringify(config));
                    delete noCallbackConfig.editorConfig.callbackUrl;
                    
                    docEditor = new DocsAPI.DocEditor("editor", noCallbackConfig);
                    
                    // Wait for editor to be ready
                    setTimeout(function() {
                        isDocumentReady = true;
                        enableSaveButton();
                        updateStatus("Editor ready - use Save button above", "");
                        console.log("OnlyOffice Editor initialized successfully (no callback mode)");
                    }, 2000);
                    
                } catch (e) {
                    console.error("Failed to initialize OnlyOffice Editor:", e);
                    document.getElementById("editor").innerHTML = 
                        \'<div class="error"><h2>Editor Initialization Failed</h2><p>\' + e.message + \'</p></div>\';
                    updateStatus("Initialization failed", "error");
                }
            };
            script.onerror = function() {
                console.log("Failed to load OnlyOffice from:", onlyOfficeUrls[urlIndex]);
                tryLoadOnlyOffice(urlIndex + 1);
            };
            document.head.appendChild(script);
        }
        
        // Start loading
        updateStatus("Loading OnlyOffice...", "saving");
        tryLoadOnlyOffice(0);
        
        // Keyboard shortcut for save
        document.addEventListener("keydown", function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === "s") {
                e.preventDefault();
                if (!document.getElementById("saveBtn").disabled) {
                    manualSave();
                }
            }
        });
    </script>
</body>
</html>';
    }

    private function getBaseUrl(): string
    {
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8081';
        
        // For Docker environments
        if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) {
            $port = explode(':', $host)[1] ?? '8081';
            return "http://host.docker.internal:{$port}";
        }
        
        return "{$protocol}://{$host}";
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