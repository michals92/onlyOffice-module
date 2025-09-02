define(['views/record/list'], (ListView) => {
    
    return class extends ListView {
        
        setup() {
            super.setup();
            
            console.log('OnlyOffice: Document list view initialized');
            console.log('OnlyOffice: Document list view scope:', this.scope);
        }
        
        setupMassActionItems() {
            super.setupMassActionItems();
            
            if (this.getUser().isAdmin() || this.getAcl().checkScope('OnlyOfficeDocument', 'edit')) {
                this.addMassAction('convertDocuments', {
                    label: 'Convert Selected',
                    iconClass: 'fas fa-exchange-alt'
                });
                
                this.addMassAction('shareDocuments', {
                    label: 'Share Selected', 
                    iconClass: 'fas fa-share'
                });
            }
        }
        
        massActionConvertDocuments() {
            const ids = this.checkedList;
            
            if (!ids.length) {
                Espo.Ui.warning('No documents selected');
                return;
            }
            
            this.createView('convertModal', 'onlyoffice:views/modals/convert-documents', {
                documentIds: ids
            }, (view) => {
                view.render();
            });
        }
        
        massActionShareDocuments() {
            const ids = this.checkedList;
            
            if (!ids.length) {
                Espo.Ui.warning('No documents selected');
                return;
            }
            
            this.createView('shareModal', 'onlyoffice:views/modals/share-documents', {
                documentIds: ids
            }, (view) => {
                view.render();
            });
        }
    };
    
});