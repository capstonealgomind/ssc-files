export function formatStudentIdForDisplay(value) {
    return String(value ?? '').replace(/^([a-z0-9]{2})([a-z0-9])([a-z0-9]{4})$/i, '$1-$2-$3');
}
