# OnlyOffice EspoCRM Module v7.1.0

Clean, optimized OnlyOffice Document Editor integration for EspoCRM with fullscreen support.

## Quick Installation

1. **Install Node.js** (if needed)
2. **Download dependencies:** `npm install`
3. **Build module:** `npm run package`
4. **Install in EspoCRM:**
   - Go to Admin → Extensions
   - Upload `OnlyOffice-Module.zip`
   - Install and restart

## Setup OnlyOffice Server

You need a running OnlyOffice Document Server. Choose one:

### Option 1: Docker (Recommended)
```bash
docker run -d -p 8081:80 onlyoffice/documentserver
```

### Option 2: Manual Installation
Download from: https://www.onlyoffice.com/download-docs.aspx

## Features
- ✅ Edit Word, Excel, PowerPoint documents
- ✅ Real-time collaboration
- ✅ Fullscreen editing interface
- ✅ Auto-save functionality
- ✅ Multi-format support (.docx, .xlsx, .pptx, .odt, .ods, .odp)

## Supported File Types
- **Word:** docx, doc, odt, pdf
- **Excel:** xlsx, xls, ods, csv  
- **PowerPoint:** pptx, ppt, odp

## Configuration
Set your OnlyOffice server URL in EspoCRM Admin → System → Settings → OnlyOffice URL (default: http://adress:port)

That's it! 🎉