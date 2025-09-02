define(['views/record/detail'], (DetailView) => {
    
    return class extends DetailView {
        
        setup() {
            super.setup();
            
            console.log('OnlyOffice: Document detail view initialized');
            console.log('OnlyOffice: Document detail view scope:', this.scope);
            console.log('OnlyOffice: Document detail view model:', this.model);
        }
        
        setupActionItems() {
            super.setupActionItems();
            
            this.addMenuItem('buttons', {
                name: 'openInEditor',
                label: 'Open in Editor',
                iconClass: 'fas fa-edit',
                action: 'openInEditor'
            });
            
            this.addMenuItem('buttons', {
                name: 'downloadDocument',
                label: 'Download',
                iconClass: 'fas fa-download',
                action: 'downloadDocument'
            });
            
            if (this.getAcl().checkScope('OnlyOfficeDocument', 'edit')) {
                this.addMenuItem('buttons', {
                    name: 'convertDocument',
                    label: 'Convert',
                    iconClass: 'fas fa-exchange-alt',
                    action: 'convertDocument'
                });
                
                this.addMenuItem('buttons', {
                    name: 'shareDocument',
                    label: 'Share',
                    iconClass: 'fas fa-share',
                    action: 'shareDocument'
                });
            }
        }
        
        actionOpenInEditor() {
            const documentId = this.model.id;
            
            Espo.Ajax.getRequest(`OnlyOfficeDocument/${documentId}/editorUrl`).then(response => {
                if (response.editorUrl) {
                    window.open(response.editorUrl, '_blank');
                } else {
                    Espo.Ui.error('Unable to open document in editor');
                }
            });
        }
        
        actionDownloadDocument() {
            const fileUrl = this.model.get('fileUrl');
            const downloadUrl = this.model.get('downloadUrl');
            
            if (downloadUrl || fileUrl) {
                window.open(downloadUrl || fileUrl, '_blank');
            } else {
                Espo.Ui.error('No download URL available');
            }
        }
        
        actionConvertDocument() {
            this.createView('convertModal', 'onlyoffice:views/modals/convert-document', {
                model: this.model
            }, (view) => {
                view.render();
            });
        }
        
        actionShareDocument() {
            this.createView('shareModal', 'onlyoffice:views/modals/share-document', {
                model: this.model
            }, (view) => {
                view.render();
            });
        }
    };
    
});