define(['app'], (App) => {
    
    return class extends App {
        
        setup() {
            super.setup();
            
            console.log('OnlyOffice module loaded');
            
            this.on('ready', () => {
                this.initializeOnlyOfficeIntegration();
            });
        }
        
        initializeOnlyOfficeIntegration() {
            console.log('OnlyOffice: Initializing document integration');
            
            // Register OnlyOffice-specific handlers
            this.on('onlyoffice:document:created', (data) => {
                this.handleDocumentCreated(data);
            });
            
            this.on('onlyoffice:document:saved', (data) => {
                this.handleDocumentSaved(data);
            });
        }
        
        handleDocumentCreated(data) {
            console.log('OnlyOffice: Document created', data);
            Espo.Ui.success('Document created successfully');
        }
        
        handleDocumentSaved(data) {
            console.log('OnlyOffice: Document saved', data);
            Espo.Ui.success('Document saved successfully');
        }
    };
    
});