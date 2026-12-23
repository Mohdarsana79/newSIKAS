/**
 * Resolves the initial active tab from the `?tab=` URL query parameter
 * when valid for the current Summary page, falling back to `defaultTab`.
 */
export function resolveInitialTab(
    validTabs: readonly string[],
    defaultTab = 'Rka Tahapan',
): string {
    if (typeof window === 'undefined') {
        return defaultTab;
    }

    const requestedTab = new URLSearchParams(window.location.search).get('tab');

    return requestedTab && validTabs.includes(requestedTab) ? requestedTab : defaultTab;
}
