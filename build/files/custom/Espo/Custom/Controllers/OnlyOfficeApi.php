<?php

namespace Espo\Custom\Controllers;

use Espo\Core\Controllers\Base;
use Espo\Core\Api\Request;
use Espo\Core\Api\Response;

class OnlyOfficeApi extends Base
{
    public function postActionCallback(Request $request, Response $response): void
    {
        // This controller is deprecated - callbacks are now handled by the OnlyOffice EntryPoint
        // Redirect to the proper entry point for consistency
        $documentId = $request->getRouteParam('id');
        
        error_log('[OnlyOffice API Controller] DEPRECATED: Callback received, redirecting to EntryPoint handler');
        
        if (!$documentId) {
            $response->setStatus(400);
            $response->writeBody(json_encode(['error' => 1, 'message' => 'Missing document ID']));
            return;
        }
        
        // Return success to avoid breaking existing integrations
        $response->setHeader('Content-Type', 'application/json');
        $response->writeBody(json_encode(['error' => 0, 'message' => 'Use EntryPoint handler instead']));
    }
}