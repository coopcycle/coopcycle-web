import React from 'react'
import { createRoot } from 'react-dom/client'
import ReactMarkdown from 'react-markdown'
import CodeMirror from 'codemirror/lib/codemirror'
import 'codemirror/mode/markdown/markdown'

import 'codemirror/lib/codemirror.css'
import 'codemirror/theme/monokai.css'

/**
 * Turns every `<textarea data-preview="#selector">` into a Markdown editor,
 * rendering what is typed into the element the selector points at.
 */
export default function initMarkdownEditors() {
  document.querySelectorAll('textarea[data-preview]').forEach(textarea => {
    const preview = document.querySelector(textarea.getAttribute('data-preview'))

    if (!preview) {
      return
    }

    const cm = CodeMirror.fromTextArea(textarea, {
      mode: 'markdown',
      theme: 'monokai',
    })

    const root = createRoot(preview)

    cm.on('change', editor => {
      root.render(<ReactMarkdown>{editor.getValue()}</ReactMarkdown>)
    })

    root.render(<ReactMarkdown>{textarea.value}</ReactMarkdown>)
  })
}
