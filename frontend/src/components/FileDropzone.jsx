import { useRef, useState } from 'react'
import PropTypes from 'prop-types'
import { FileText, UploadCloud, X } from 'lucide-react'
import { DOCUMENT_FILE_ACCEPT, DOCUMENT_FILE_EXTENSIONS, DOCUMENT_FILE_LABEL } from '../utils/fileTypes.js'

const MAX_FILES = 5
const MAX_SIZE = 5 * 1024 * 1024

export default function FileDropzone({ files, onChange, error, disabled = false, maxFiles = MAX_FILES }) {
  const inputRef = useRef(null)
  const [dragging, setDragging] = useState(false)
  const fileLimit = Math.max(0, Math.min(MAX_FILES, maxFiles))

  const addFiles = (incoming) => {
    const next = [...files]
    for (const file of incoming) {
      if (next.length >= fileLimit) {
        onChange(next, `You can attach up to ${fileLimit} more files.`)
        return
      }
      if (file.size > MAX_SIZE) {
        onChange(next, `${file.name} is larger than 5 MB.`)
        return
      }
      const extension = file.name.split('.').pop()?.toLowerCase()
      if (!DOCUMENT_FILE_EXTENSIONS.has(extension)) {
        onChange(next, 'Choose a PDF, DOCX, Excel, or supported image file.')
        return
      }
      if (!next.some((existing) => existing.name === file.name && existing.size === file.size)) next.push(file)
    }
    onChange(next, '')
  }

  return (
    <div className="file-dropzone-wrap">
      <button
        className={`file-dropzone${dragging ? ' is-dragging' : ''}`}
        type="button"
        disabled={disabled || fileLimit === 0}
        onClick={() => inputRef.current?.click()}
        onDragOver={(event) => { event.preventDefault(); setDragging(true) }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => { event.preventDefault(); setDragging(false); addFiles(Array.from(event.dataTransfer.files)) }}
      >
        <UploadCloud size={21} />
        <span><strong>Attach documents</strong><small>{DOCUMENT_FILE_LABEL} · {fileLimit} files max · 5 MB each</small></span>
      </button>
      <input ref={inputRef} className="sr-only" type="file" accept={DOCUMENT_FILE_ACCEPT} multiple disabled={disabled || fileLimit === 0} onChange={(event) => { addFiles(Array.from(event.target.files || [])); event.target.value = '' }} />
      {files.length > 0 && <ul className="file-list">{files.map((file, index) => (
        <li key={`${file.name}-${file.size}-${index}`}><FileText size={15} /><span>{file.name}<small>{(file.size / (1024 * 1024)).toFixed(2)} MB</small></span><button type="button" disabled={disabled} aria-label={`Remove ${file.name}`} onClick={() => onChange(files.filter((_, fileIndex) => fileIndex !== index), '')}><X size={15} /></button></li>
      ))}</ul>}
      {error && <p className="form-error" role="alert">{error}</p>}
    </div>
  )
}

FileDropzone.propTypes = {
  files: PropTypes.arrayOf(PropTypes.instanceOf(File)).isRequired,
  onChange: PropTypes.func.isRequired,
  error: PropTypes.string,
  disabled: PropTypes.bool,
  maxFiles: PropTypes.number,
}
