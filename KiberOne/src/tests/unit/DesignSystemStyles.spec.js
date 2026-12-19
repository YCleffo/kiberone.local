import { readFileSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const source = (relative) => readFileSync(path.resolve(__dirname, '../../', relative), 'utf8')

describe('shared CSS ownership', () => {
    it('does not reintroduce a high-specificity form override layer', () => {
        const forms = source('shared/styles/forms.css')
        expect(forms).not.toContain('!important')
        expect(forms).not.toContain(':is(#app, .modal)')
        expect(forms).not.toContain('.app-dropdown-menu__')
    })

    it.each([
        ['shared/ui/forms/choices/AppSwitch.vue', '.app-switch-wrapper'],
        ['shared/ui/feedback/dialogs/AppModalHeader.vue', '.app-modal-header'],
        ['shared/ui/forms/files/AppFileDropzone.vue', '.app-file-dropzone__zone'],
        ['shared/ui/forms/choices/AppRadioGroup.vue', '.btn-radio']
    ])('keeps %s styles with the owning component', (file, selector) => {
        const base = source('shared/styles/base.css')
        const component = source(file)
        expect(base).not.toContain(`${selector} {`)
        expect(component).toContain('<style scoped>')
        expect(component).toContain(`${selector} {`)
    })
})
