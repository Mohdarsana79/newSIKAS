import { useEffect, useState } from 'react';

const MOBILE_QUERY = '(max-width: 767px)';
const TABLET_OR_MOBILE_QUERY = '(max-width: 1023px)';

function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState<boolean>(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia === 'undefined') {
            return false;
        }
        return window.matchMedia(query).matches;
    });

    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia === 'undefined') {
            return;
        }

        const mediaQuery = window.matchMedia(query);
        const update = () => setMatches(mediaQuery.matches);
        update();

        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', update);
            return () => mediaQuery.removeEventListener('change', update);
        }

        mediaQuery.addListener(update);
        return () => mediaQuery.removeListener(update);
    }, [query]);

    return matches;
}

/** True pada layar HP / Android (< 768px). */
export function useIsMobile(): boolean {
    return useMediaQuery(MOBILE_QUERY);
}

/** True pada layar HP & Tablet portrait (< 1024px) tempat Android Shell aktif. */
export function useIsTabletOrMobile(): boolean {
    return useMediaQuery(TABLET_OR_MOBILE_QUERY);
}

export default useIsMobile;
