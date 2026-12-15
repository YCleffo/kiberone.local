import { config } from '@vue/test-utils'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppCheckboxGroup from '@/shared/ui/forms/choices/AppCheckboxGroup.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppFileDropzone from '@/shared/ui/forms/files/AppFileDropzone.vue'
import AppConfirmDialog from '@/shared/ui/feedback/dialogs/AppConfirmDialog.vue'
import AppCard from '@/shared/ui/display/AppCard.vue'
import vVibrate from '@/shared/lib/directives/vVibrate.js'

config.global.components = {
    ...config.global.components,
    AppIcon,
    AppButton,
    AppInput,
    AppSelect,
    AppTextarea,
    AppSpinner,
    AppLoading,
    AppEmptyState,
    AppBadge,
    AppTabs,
    AppCheckboxGroup,
    AppAvatar,
    AppFormActions,
    AppForm,
    AppSlider,
    AppSearchBar,
    AppModalHeader,
    AppSwitch,
    AppFileDropzone,
    AppConfirmDialog,
    AppCard
}

config.global.directives = {
    ...config.global.directives,
    vibrate: vVibrate
}
