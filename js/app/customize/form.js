import React from 'react'
import { createRoot } from 'react-dom/client'
import ThemeColorPicker from './ThemeColorPicker'
import Dropzone from 'dropzone'

import HomepageEditor from './HomepageEditor'
import initMarkdownEditors from '../widgets/markdown-editor'

import './form.scss'

import 'swiper/css';
import 'swiper/css/navigation'
import 'swiper/css/free-mode'

import '../restaurant/list.scss'

import "dropzone/dist/dropzone.css"

import '@mdxeditor/editor/style.css'

import '@uppy/core/css/style.min.css';
import '@uppy/dashboard/css/style.min.css';
import '@uppy/image-editor/css/style.min.css';

import 'skeleton-screen-css/dist/index.scss'

import '../delivery/homepage.scss'

Dropzone.autoDiscover = false

const themeEl = document.getElementById('theme-color-pickers')
if (themeEl) {
  const { dataset } = themeEl
  createRoot(themeEl).render(
    <ThemeColorPicker
      initialValues={{
        'primary':           dataset.primary,
        'primary-content':   dataset.primaryContent,
        'secondary':         dataset.secondary,
        'secondary-content': dataset.secondaryContent,
      }}
      labels={{
        primaryGroup:        dataset.labelPrimaryGroup,
        helpPrimaryGroup:    dataset.helpPrimaryGroup,
        primary:             dataset.labelPrimary,
        primaryContent:      dataset.labelPrimaryContent,
        secondaryGroup:      dataset.labelSecondaryGroup,
        helpSecondaryGroup:  dataset.helpSecondaryGroup,
        secondary:           dataset.labelSecondary,
        secondaryContent:    dataset.labelSecondaryContent,
      }}
    />
  )
}

initMarkdownEditors()

const dzEl = document.getElementById('banner-dropzone')

if (dzEl) {
  new Dropzone(dzEl, {
    url: dzEl.dataset.dropzoneUrl,
    acceptedFiles: 'image/svg,image/svg+xml,image/jpeg,image/png',
    // dictDefaultMessage: t('DROPZONE_DEFAULT_MESSAGE'),
    maxFiles: 1,
    // params,
    // Set clickable = false, to avoid limiting file explorers
    // behaving differently on different operating systems
    clickable: false,
    init: function() {
      const dz = this
      // @see https://github.com/enyo/dropzone/wiki/FAQ#how-to-show-files-already-stored-on-server
      if (dzEl.dataset.dropzoneImage) {
        $.ajax({
          type: 'HEAD',
          async: true,
          url: dzEl.dataset.dropzoneImage,
          success: function(message, text, jqXHR) {
            const filesize = jqXHR.getResponseHeader('Content-Length')
            const filename = dzEl.dataset.dropzoneImage.substr(dzEl.dataset.dropzoneImage.lastIndexOf('/') + 1)
            dz.displayExistingFile({ name: filename, size: filesize }, dzEl.dataset.dropzoneImage)
          }
        })
      }
    }
  })
}

// https://editorjs.io/configuration/#change-the-default-block

const homepageEditorEl = document.getElementById('homepage-editor')

if (homepageEditorEl) {
  // console.log(homepageEditorEl.dataset.ctaIcon)
  createRoot(homepageEditorEl).render(
    <HomepageEditor
      blocks={JSON.parse(homepageEditorEl.dataset.blocks)}
      cuisines={JSON.parse(homepageEditorEl.dataset.cuisines)}
      shopTypes={JSON.parse(homepageEditorEl.dataset.shopTypes)}
      uploadEndpoint={homepageEditorEl.dataset.uploadEndpoint}
      deliveryForms={JSON.parse(homepageEditorEl.dataset.deliveryForms)}
      shopCollections={JSON.parse(homepageEditorEl.dataset.shopCollections)}
      edenredEnabled={homepageEditorEl.dataset.edenredEnabled === 'true'}
    />
  )
}
