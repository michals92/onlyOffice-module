define(['views/record/edit'], (EditView) => {
    
    return class extends EditView {
        
        setup() {
            super.setup();
            
            console.log('OnlyOffice: Document edit view initialized');
            
            this.listenTo(this.model, 'change:documentType', () => {
                this.updateFileTypeOptions();
            });
        }
        
        updateFileTypeOptions() {
            const documentType = this.model.get('documentType');
            const fileTypeField = this.getFieldView('fileType');
            
            if (!fileTypeField) return;
            
            let options = [];
            
            switch (documentType) {
                case 'Word':
                    options = ['docx', 'doc', 'odt', 'pdf'];
                    break;
                case 'Excel':
                    options = ['xlsx', 'xls', 'ods'];
                    break;
                case 'PowerPoint':
                    options = ['pptx', 'ppt', 'odp'];
                    break;
                default:
                    options = ['docx', 'xlsx', 'pptx'];
            }
            
            fileTypeField.setOptionList(options);
            fileTypeField.reRender();
        }
        
        afterRender() {
            super.afterRender();
            this.updateFileTypeOptions();
        }
    };
    
});