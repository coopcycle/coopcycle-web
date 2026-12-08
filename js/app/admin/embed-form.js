import initMarkdownEditors from '../widgets/markdown-editor'

initMarkdownEditors()

/**
 * When a store is selected, each setting is inherited from it unless its
 * "override" checkbox is ticked: show the store's value in place of the field.
 * Without a store, the form's own settings always apply.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/5432
 */
function toggle(el, visible) {
  el.style.display = visible ? '' : 'none'
}

function initStoreInheritance() {
  const storeSelect = document.querySelector('select[name$="[store]"]')
  if (!storeSelect) {
    return
  }

  const settings = document.querySelectorAll('[data-embed-setting]')

  const update = () => {
    const option = storeSelect.selectedOptions[0]
    const hasStore = !!storeSelect.value

    settings.forEach(setting => {
      const key = setting.dataset.embedSetting
      const overrideCheckbox = setting.querySelector('[data-embed-setting-override] input[type="checkbox"]')
      const inherits = hasStore && !overrideCheckbox.checked

      // Not the "hidden" attribute: Bootstrap's .help-block display wins over it
      toggle(setting.querySelector('[data-embed-setting-override]'), hasStore)
      toggle(setting.querySelector('[data-embed-setting-field]'), !inherits)
      toggle(setting.querySelector('[data-embed-setting-inherited]'), inherits)

      if (inherits) {
        const valueEl = setting.querySelector('[data-embed-setting-inherited-value]')
        // e.g. "pricing-rule-set" -> option.dataset.pricingRuleSet
        const datasetKey = key.replace(/-([a-z])/g, (m, c) => c.toUpperCase())
        const value = option.dataset[datasetKey] ?? ''

        if (key === 'with-weight') {
          valueEl.textContent = value === '1' ? valueEl.dataset.yes : valueEl.dataset.no
        } else {
          valueEl.textContent = value || valueEl.dataset.none
        }
      }
    })
  }

  storeSelect.addEventListener('change', update)
  settings.forEach(setting => {
    setting
      .querySelector('[data-embed-setting-override] input[type="checkbox"]')
      .addEventListener('change', update)
  })

  update()
}

initStoreInheritance()
