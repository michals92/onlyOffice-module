define('custom:views/document/detail', ['views/record/detail'], function (Dep) {
    
    return Dep.extend({
        
        setup: function () {
            Dep.prototype.setup.call(this);
            
            // Only add button if file is attached
            this.listenTo(this.model, 'change', function() {
                this.controlOnlyOfficeButton();
            }.bind(this));
            
            this.controlOnlyOfficeButton();
        },
        
        controlOnlyOfficeButton: function() {
            var fileName = this.model.get('fileName') || '';
            
            if (fileName && this.isFileTypeSupported(fileName)) {
                this.addButton({
                    name: 'onlyOfficeEdit',
                    label: 'Edit in OnlyOffice',
                    action: 'onlyOfficeEdit',
                    style: 'primary',
                    iconClass: 'fas fa-edit'
                });
            } else {
                this.removeButton('onlyOfficeEdit');
            }
        },
        
        isFileTypeSupported: function(fileName) {
            if (!fileName) return false;
            
            var extension = fileName.split('.').pop().toLowerCase();
            var supportedFormats = [
                'docx', 'doc', 'odt', 'rtf', 'txt', 'pdf',
                'xlsx', 'xls', 'ods', 'csv', 
                'pptx', 'ppt', 'odp'
            ];
            
            return supportedFormats.includes(extension);
        },
        
        actionOnlyOfficeEdit: function () {
            var fileName = this.model.get('fileName') || '';
            
            if (!fileName) {
                this.notify('No file attached', 'warning');
                return;
            }
            
            if (!this.isFileTypeSupported(fileName)) {
                this.notify('File format not supported by OnlyOffice', 'warning');
                return;
            }
            
            this.openOnlyOfficeEditor();
        },
        
        openOnlyOfficeEditor: function() {
            this.notify('🚀 Opening OnlyOffice Editor (Full-Screen Enhanced)...', 'info');
            
            // Use the embedded endpoint with full-screen enhancements
            var editorUrl = window.location.origin + '/?entryPoint=OnlyOfficeSimple&action=edit&id=' + this.model.id;
            
            console.log('[OnlyOffice] Opening full-screen enhanced editor:', editorUrl);
            
            // Calculate optimal window size based on screen
            var screenWidth = window.screen.availWidth;
            var screenHeight = window.screen.availHeight;
            
            // Open editor in new window with maximized dimensions
            var editorWindow = window.open(
                editorUrl, 
                'onlyoffice_fullscreen_' + this.model.id,
                `width=${screenWidth},height=${screenHeight},left=0,top=0,scrollbars=no,resizable=yes,menubar=no,toolbar=no,location=no,status=no`
            );
            
            if (!editorWindow) {
                this.notify('❌ Pop-up blocked! Please allow pop-ups and try again.', 'error');
                return;
            }
            
            // Apply full-screen enhancements when window loads
            var self = this;
            setTimeout(function() {
                try {
                    // Add full-screen CSS class to the editor window
                    if (editorWindow.document && editorWindow.document.body) {
                        editorWindow.document.body.classList.add('onlyoffice-fullscreen-mode');
                        
                        // Add keyboard shortcuts
                        editorWindow.addEventListener('keydown', function(e) {
                            // F11 - Toggle browser full-screen
                            if (e.key === 'F11') {
                                e.preventDefault();
                                if (editorWindow.document.fullscreenElement) {
                                    editorWindow.document.exitFullscreen();
                                } else {
                                    editorWindow.document.documentElement.requestFullscreen();
                                }
                            }
                            
                            // Ctrl/Cmd + 0 - Reset zoom
                            if ((e.ctrlKey || e.metaKey) && e.key === '0') {
                                e.preventDefault();
                                editorWindow.document.body.style.zoom = '100%';
                            }
                            
                            // Esc - Exit full-screen mode
                            if (e.key === 'Escape' && editorWindow.document.fullscreenElement) {
                                editorWindow.document.exitFullscreen();
                            }
                        });
                        
                        console.log('[OnlyOffice] Full-screen enhancements applied');
                    }
                } catch (e) {
                    console.log('[OnlyOffice] Cross-origin restrictions prevent direct enhancement');
                }
            }, 2000);
            
            editorWindow.focus();
            
            this.notify('✅ Full-screen editor opened! Press F11 for browser full-screen, use OnlyOffice toolbar for editor full-screen.', 'success');
            
            // Monitor window closure with enhanced feedback
            var checkClosed = setInterval(function() {
                try {
                    if (editorWindow.closed) {
                        clearInterval(checkClosed);
                        
                        console.log('[OnlyOffice] Full-screen editor closed, refreshing document');
                        self.notify('🔄 Editor closed. Checking for updates...', 'info');
                        
                        // Refresh to show any manual saves
                        setTimeout(function() {
                            self.model.fetch().then(function() {
                                self.notify('✅ Document updated! Full-screen editing complete.', 'success');
                            }).catch(function(error) {
                                console.error('[OnlyOffice] Refresh error:', error);
                                self.notify('⚠️ Please refresh page to see changes.', 'warning');
                            });
                        }, 1000);
                    }
                } catch (e) {
                    // Normal cross-origin error
                }
            }, 2000);
            
            // Clear monitoring after 30 minutes
            setTimeout(function() {
                clearInterval(checkClosed);
            }, 1800000);
        }
    });
});