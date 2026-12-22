export const DOCUMENT_FILE_EXTENSIONS = new Set([
  'pdf', 'docx', 'xls', 'xlsx',
  'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
  'avif', 'heic', 'heif',
])

export const DOCUMENT_FILE_ACCEPT = '.pdf,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif,.webp,.bmp,.tif,.tiff,.avif,.heic,.heif'
export const DOCUMENT_FILE_LABEL = 'PDF, DOCX, XLS/XLSX, JPG/PNG, GIF, WEBP, BMP, TIFF, AVIF, HEIC/HEIF'

export const RECEIPT_FILE_EXTENSIONS = new Set([
  'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
  'avif', 'heic', 'heif',
])

export const RECEIPT_FILE_ACCEPT = '.pdf,.jpg,.jpeg,.png,.gif,.webp,.bmp,.tif,.tiff,.avif,.heic,.heif'
export const RECEIPT_FILE_LABEL = 'PDF or images (JPG/PNG, GIF, WEBP, BMP, TIFF, AVIF, HEIC/HEIF)'

export const RECEIPT_MIME_TYPES = new Set([
  'application/pdf',
  'image/jpeg', 'image/png', 'image/gif', 'image/webp',
  'image/bmp', 'image/x-ms-bmp', 'image/x-bmp', 'image/tiff', 'image/x-tiff',
  'image/avif', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence',
])

export const PREVIEWABLE_IMAGE_MIME_TYPES = new Set([
  'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-ms-bmp', 'image/x-bmp', 'image/avif',
])

export function isSupportedReceiptFile(file) {
  const extension = file.name.split('.').pop()?.toLowerCase()
  return RECEIPT_FILE_EXTENSIONS.has(extension)
    && (!file.type || RECEIPT_MIME_TYPES.has(file.type))
}
