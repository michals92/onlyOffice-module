<?php

namespace Espo\Modules\OnlyOffice\Controllers;

use Espo\Core\Api\Request;
use Espo\Core\Api\Response;
use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Exceptions\NotFound;

class OnlyOfficeDocument extends \Espo\Core\Templates\Controllers\Base
{
    public function actionCreateDocument(Request $request, Response $response): void
    {
        $data = $request->getParsedBody();
        
        if (!$data) {
            throw new BadRequest('No data provided');
        }

        $documentService = $this->getRecordService();
        $result = $documentService->createDocument($data);
        
        $response->writeBody(json_encode($result));
    }

    public function actionGetEditorUrl(Request $request, Response $response): void
    {
        $id = $request->getRouteParam('id');
        
        if (!$id) {
            throw new BadRequest('Document ID is required');
        }

        $documentService = $this->getRecordService();
        $editorUrl = $documentService->getEditorUrl($id);
        
        $response->writeBody(json_encode(['editorUrl' => $editorUrl]));
    }

    public function actionSaveDocument(Request $request, Response $response): void
    {
        $data = $request->getParsedBody();
        
        if (!$data || !isset($data['key'])) {
            throw new BadRequest('Document key is required');
        }

        $documentService = $this->getRecordService();
        $result = $documentService->saveDocument($data);
        
        $response->writeBody(json_encode($result));
    }

    public function actionGetDocumentConfig(Request $request, Response $response): void
    {
        $id = $request->getRouteParam('id');
        
        if (!$id) {
            throw new BadRequest('Document ID is required');
        }

        $documentService = $this->getRecordService();
        $config = $documentService->getDocumentConfig($id);
        
        $response->writeBody(json_encode($config));
    }

    public function actionConvertDocument(Request $request, Response $response): void
    {
        $data = $request->getParsedBody();
        
        if (!$data || !isset($data['id']) || !isset($data['format'])) {
            throw new BadRequest('Document ID and target format are required');
        }

        $documentService = $this->getRecordService();
        $result = $documentService->convertDocument($data['id'], $data['format']);
        
        $response->writeBody(json_encode($result));
    }
}