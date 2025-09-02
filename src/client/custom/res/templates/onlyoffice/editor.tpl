<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>OnlyOffice Editor - {{documentTitle}}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script type="text/javascript" src="{{onlyOfficeApiUrl}}"></script>
    <style>
        /* Full-Screen Enhanced OnlyOffice Editor v7.1.0 */
        * { box-sizing: border-box; }
        
        body { 
            margin: 0; 
            padding: 0; 
            overflow: hidden; 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #fff;
        }
        
        #editor { 
            width: 100vw !important; 
            height: 100vh !important; 
            border: none;
            display: block;
        }
        
        /* Force OnlyOffice iframe to fill entire viewport - AGGRESSIVE MODE */
        iframe, 
        #editor iframe,
        [id*="editor"] iframe,
        [class*="onlyoffice"] iframe,
        div iframe {
            width: 100vw !important;
            height: 100vh !important;
            border: none !important;
            margin: 0 !important;
            padding: 0 !important;
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            z-index: 1 !important;
            min-height: 100vh !important;
            max-height: 100vh !important;
            min-width: 100vw !important;
            max-width: 100vw !important;
        }
        
        /* Remove any container constraints */
        div, .container, .content, .main {
            height: 100vh !important;
            width: 100vw !important;
            overflow: hidden !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        
        .error { 
            padding: 20px; 
            text-align: center; 
            color: #721c24; 
            background: #f8d7da; 
            border: 1px solid #f5c6cb; 
            margin: 20px;
            border-radius: 4px;
        }
        
        /* Full-screen indicator */
        .fullscreen-indicator {
            position: fixed;
            top: 10px;
            right: 10px;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 12px;
            z-index: 10000;
            opacity: 0;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }
        
        .fullscreen-indicator.show {
            opacity: 1;
        }
        
        /* Keyboard shortcuts help */
        .shortcuts-help {
            position: fixed;
            bottom: 10px;
            left: 10px;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 11px;
            z-index: 10000;
            opacity: 0;
            transition: opacity 0.3s ease;
            max-width: 300px;
        }
        
        .shortcuts-help.show {
            opacity: 1;
        }
    </style>
</head>
<body>
    <div id="editor"></div>
    <div id="fullscreenIndicator" class="fullscreen-indicator">Full-Screen Mode Active</div>
    <div id="shortcutsHelp" class="shortcuts-help">
        <strong>Shortcuts:</strong> F11 (Browser), Ctrl/Cmd+0 (Reset Zoom), Esc (Exit), Double-click OnlyOffice toolbar for editor full-screen
    </div>
    
    <script type="text/javascript">
        var docEditor;
        var config = {{{configJson}}};
        var isFullScreen = false;
        
        // Full-screen enhancement functions
        function showIndicator(elementId, duration = 3000) {
            var element = document.getElementById(elementId);
            element.classList.add('show');
            setTimeout(function() {
                element.classList.remove('show');
            }, duration);
        }
        
        function setupKeyboardShortcuts() {
            document.addEventListener('keydown', function(e) {
                // F11 - Toggle browser full-screen
                if (e.key === 'F11') {
                    e.preventDefault();
                    if (document.fullscreenElement) {
                        document.exitFullscreen();
                        isFullScreen = false;
                    } else {
                        document.documentElement.requestFullscreen();
                        isFullScreen = true;
                        showIndicator('fullscreenIndicator');
                    }
                }
                
                // Ctrl/Cmd + 0 - Reset zoom
                if ((e.ctrlKey || e.metaKey) && e.key === '0') {
                    e.preventDefault();
                    document.body.style.zoom = '100%';
                    showIndicator('fullscreenIndicator');
                }
                
                // Esc - Exit full-screen mode
                if (e.key === 'Escape' && document.fullscreenElement) {
                    document.exitFullscreen();
                    isFullScreen = false;
                }
                
                // Ctrl/Cmd + Shift + F - Toggle shortcuts help
                if ((e.ctrlKey || e.metaKey) && e.shiftKey && e.key === 'F') {
                    e.preventDefault();
                    showIndicator('shortcutsHelp', 5000);
                }
            });
            
            // Monitor full-screen changes
            document.addEventListener('fullscreenchange', function() {
                if (document.fullscreenElement) {
                    isFullScreen = true;
                    showIndicator('fullscreenIndicator');
                } else {
                    isFullScreen = false;
                }
            });
        }
        
        function optimizeEditorHeight() {
            var editor = document.getElementById('editor');
            var newHeight = window.innerHeight;
            var newWidth = window.innerWidth;
            
            console.log('OnlyOffice iframe height optimization:', newHeight + 'px', '(Viewport:', newWidth + 'x' + newHeight + ')');
            
            // Force editor container
            if (editor) {
                editor.style.width = '100vw';
                editor.style.height = '100vh';
                editor.style.position = 'absolute';
                editor.style.top = '0';
                editor.style.left = '0';
            }
            
            // Force all iframes to fill viewport
            var iframes = document.querySelectorAll('iframe');
            iframes.forEach(function(iframe) {
                iframe.style.setProperty('width', '100vw', 'important');
                iframe.style.setProperty('height', '100vh', 'important');
                iframe.style.setProperty('position', 'absolute', 'important');
                iframe.style.setProperty('top', '0', 'important');
                iframe.style.setProperty('left', '0', 'important');
                iframe.style.setProperty('border', 'none', 'important');
                iframe.style.setProperty('margin', '0', 'important');
                iframe.style.setProperty('padding', '0', 'important');
            });
            
            // Also force any nested content
            var onlyofficeContainers = document.querySelectorAll('[id*="onlyoffice"], [class*="onlyoffice"], [id*="editor"]');
            onlyofficeContainers.forEach(function(container) {
                container.style.setProperty('width', '100vw', 'important');
                container.style.setProperty('height', '100vh', 'important');
            });
        }
        
        window.onload = function() {
            if (typeof DocsAPI === "undefined") {
                document.getElementById('editor').innerHTML = 
                    '<div class="error">OnlyOffice Document Server is not available. Please check your configuration.</div>';
                return;
            }
            
            // Initialize editor
            docEditor = new DocsAPI.DocEditor("editor", config);
            
            // Setup enhancements
            setupKeyboardShortcuts();
            
            // Show initial help
            setTimeout(function() {
                showIndicator('shortcutsHelp', 4000);
            }, 2000);
            
            // Optimize height on resize
            window.addEventListener('resize', optimizeEditorHeight);
            
            // Aggressive height optimization - multiple attempts
            setTimeout(optimizeEditorHeight, 1000);
            setTimeout(optimizeEditorHeight, 2000);
            setTimeout(optimizeEditorHeight, 3000);
            setTimeout(optimizeEditorHeight, 5000);
            
            // Continuous monitoring for iframe creation - AGGRESSIVE MODE
            var heightOptimizeInterval = setInterval(function() {
                var iframes = document.querySelectorAll('iframe');
                if (iframes.length > 0) {
                    optimizeEditorHeight();
                    
                    // Extra aggressive force on all OnlyOffice elements
                    iframes.forEach(function(iframe) {
                        iframe.style.setProperty('width', '100vw', 'important');
                        iframe.style.setProperty('height', '100vh', 'important');
                        iframe.style.setProperty('position', 'absolute', 'important');
                        iframe.style.setProperty('top', '0', 'important');
                        iframe.style.setProperty('left', '0', 'important');
                        iframe.style.setProperty('border', 'none', 'important');
                        iframe.style.setProperty('z-index', '1', 'important');
                    });
                }
            }, 500);
            
            // MutationObserver to catch any new iframes
            var observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.type === 'childList') {
                        var newIframes = document.querySelectorAll('iframe');
                        if (newIframes.length > 0) {
                            console.log('OnlyOffice: New iframe detected, forcing full-screen');
                            optimizeEditorHeight();
                        }
                    }
                });
            });
            
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
            
            console.log('[OnlyOffice] Full-screen enhanced editor v7.1.0 initialized');
        };
    </script>
</body>
</html>