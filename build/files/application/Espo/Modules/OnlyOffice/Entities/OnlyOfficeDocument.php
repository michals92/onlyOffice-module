<?php

namespace Espo\Modules\OnlyOffice\Entities;

use Espo\Core\Templates\Entities\Base;

class OnlyOfficeDocument extends Base
{
    public const ENTITY_TYPE = 'OnlyOfficeDocument';
    
    public const STATUS_DRAFT = 'Draft';
    public const STATUS_IN_PROGRESS = 'InProgress';
    public const STATUS_REVIEW = 'Review';
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_ARCHIVED = 'Archived';
    
    public const DOCUMENT_TYPE_WORD = 'Word';
    public const DOCUMENT_TYPE_EXCEL = 'Excel';
    public const DOCUMENT_TYPE_POWERPOINT = 'PowerPoint';
    
    public const SHARE_MODE_VIEW = 'view';
    public const SHARE_MODE_EDIT = 'edit';
    public const SHARE_MODE_COMMENT = 'comment';

    protected function _setName($value)
    {
        $this->valuesContainer['name'] = trim($value);
        return $this;
    }

    protected function _setDocumentKey($value)
    {
        $this->valuesContainer['documentKey'] = $value;
        return $this;
    }

    public function getDocumentKey(): ?string
    {
        return $this->get('documentKey');
    }

    public function getFileType(): ?string
    {
        return $this->get('fileType');
    }

    public function getDocumentType(): ?string
    {
        return $this->get('documentType');
    }

    public function isShared(): bool
    {
        return (bool) $this->get('isShared');
    }

    public function getShareMode(): ?string
    {
        return $this->get('shareMode');
    }
}