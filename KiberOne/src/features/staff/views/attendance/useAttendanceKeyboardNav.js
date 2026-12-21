export function useAttendanceKeyboardNav({
    currentFocus,
    filteredStudents,
    stickyLeft,
    stickyTop,
    stickyRight,
    stickyBottom
}) {
    const setFocus = (row, column) => {
        removeActiveClass(currentFocus.value.row, currentFocus.value.column)
        currentFocus.value = { row, column }
        findCell(row, column)?.classList.add('active-cell')
    }

    const findCell = (row, column) =>
        document.querySelector(`[data-row="${row}"][data-column="${column}"]`)

    const handleKeyNavigation = (event) => {
        const navigationKeys = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight']

        if (!navigationKeys.includes(event.key)) {
            return
        }

        const isFocusedOnField =
            event.target.tagName === 'INPUT' ||
            event.target.tagName === 'SELECT' ||
            event.target.closest('.select-wrapper')

        if (isFocusedOnField) {
            if (!event.altKey) {
                return
            }
        }

        event.preventDefault()

        const rows = filteredStudents.value.length
        const { row, column } = currentFocus.value
        const visibleColumns = Array.from(document.querySelectorAll(`[data-row="${row}"][data-column]`))
            .filter((element) => element.offsetParent !== null)
            .map((element) => Number(element.dataset.column))
        const currentColumnIndex = visibleColumns.indexOf(column)

        removeActiveClass(row, column)

        if (event.key === 'ArrowUp' && row > 0) {
            currentFocus.value.row--
        } else if (event.key === 'ArrowDown' && row < rows - 1) {
            currentFocus.value.row++
        } else if (event.key === 'ArrowLeft' && currentColumnIndex > 0) {
            currentFocus.value.column = visibleColumns[currentColumnIndex - 1]
        } else if (event.key === 'ArrowRight' && currentColumnIndex < visibleColumns.length - 1) {
            currentFocus.value.column = visibleColumns[currentColumnIndex + 1]
        }

        focusCell(currentFocus.value.row, currentFocus.value.column)
    }

    const focusCell = (row, column) => {
        const cell = findCell(row, column)
        if (cell) {
            cell.focus()
            cell.classList.add('active-cell')
            ensureVisible(cell)
        }
    }

    const removeActiveClass = (row, column) => {
        findCell(row, column)?.classList.remove('active-cell')
    }

    const ensureVisible = (inputElement) => {
        const grid = document.querySelector('.table__grid .app-data-table')
        if (!grid) return
        const containerRect = grid.getBoundingClientRect()
        const inputRect = inputElement.getBoundingClientRect()

        if (inputRect.top < containerRect.top + stickyTop) {
            grid.scrollTop -= containerRect.top + stickyTop - inputRect.top
        } else if (inputRect.bottom > containerRect.bottom - stickyBottom) {
            grid.scrollTop += inputRect.bottom - (containerRect.bottom - stickyBottom)
        }

        if (inputRect.left < containerRect.left + stickyLeft) {
            grid.scrollLeft -= containerRect.left + stickyLeft - inputRect.left
        } else if (inputRect.right > containerRect.right - stickyRight) {
            grid.scrollLeft += inputRect.right - (containerRect.right - stickyRight)
        }
    }

    return { setFocus, findCell, handleKeyNavigation, focusCell, removeActiveClass, ensureVisible }
}
