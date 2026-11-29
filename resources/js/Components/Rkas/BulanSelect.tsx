import {
    createModalPortalStyles,
    createModalSelectClassNames,
    MODAL_SELECT_MAX_MENU_HEIGHT,
    useModalPortalHost,
} from '@/Components/Rkas/modalSelectPortal';
import { CalendarDays } from 'lucide-react';
import { useMemo, useRef } from 'react';
import Select, { FormatOptionLabelMeta, SingleValue } from 'react-select';

interface BulanOption {
    value: string;
    label: string;
    tahap: 1 | 2;
}

interface BulanSelectProps {
    value: string;
    onChange: (value: string) => void;
    months: string[];
    excludedMonths?: string[];
    placeholder?: string;
    ariaLabel?: string;
    disabled?: boolean;
    hasError?: boolean;
}

const TAHAP_1_MONTHS = new Set(['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni']);
const EMPTY_EXCLUDED_MONTHS: string[] = [];
const NO_BULAN_OPTIONS_MESSAGE = () => 'Bulan tidak ditemukan';

function formatBulanOptionLabel(
    option: BulanOption,
    meta: FormatOptionLabelMeta<BulanOption>,
) {
    if (meta.context === 'value') {
        return (
            <div className="flex items-center gap-1.5">
                <CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400 dark:text-slate-500" />
                <span className="truncate">{option.label}</span>
            </div>
        );
    }

    return (
        <div className="flex items-center justify-between gap-2">
            <span className="truncate">{option.label}</span>
            <span
                className={`shrink-0 rounded-full px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider ${
                    option.tahap === 1
                        ? 'bg-pastel-sky text-sky-700 dark:bg-sky/15 dark:text-sky-300'
                        : 'bg-pastel-mint text-emerald-700 dark:bg-mint/15 dark:text-emerald-300'
                }`}
            >
                Tahap {option.tahap}
            </span>
        </div>
    );
}

/**
 * Select2 Bulan modern berbasis `react-select` untuk modal Tambah & Edit RKAS / RKAS Perubahan:
 * - Seragam dengan `SatuanCombobox` (Neo-Bento light & dark mode, portal ke `DialogPanel`).
 * - Dapat diketik untuk mencari bulan, menampilkan badge Tahap 1 / Tahap 2 pada daftar pilihan,
 *   serta menyembunyikan bulan yang sudah dipilih di kartu alokasi lain.
 */
export default function BulanSelect({
    value,
    onChange,
    months,
    excludedMonths = EMPTY_EXCLUDED_MONTHS,
    placeholder = 'Pilih Bulan',
    ariaLabel,
    disabled = false,
    hasError = false,
}: BulanSelectProps) {
    const wrapperRef = useRef<HTMLDivElement>(null);
    const portalHost = useModalPortalHost(wrapperRef);

    const excludedSet = useMemo(
        () => new Set(excludedMonths.filter((m) => m && m !== value)),
        [excludedMonths, value],
    );

    const options = useMemo<BulanOption[]>(() => {
        return months
            .filter((m) => !excludedSet.has(m))
            .map((m) => ({
                value: m,
                label: m,
                tahap: TAHAP_1_MONTHS.has(m) ? 1 : 2,
            }));
    }, [months, excludedSet]);

    const selectedOption = useMemo<BulanOption | null>(() => {
        if (!value) return null;
        return (
            options.find((opt) => opt.value === value) ?? {
                value,
                label: value,
                tahap: TAHAP_1_MONTHS.has(value) ? 1 : 2,
            }
        );
    }, [options, value]);

    const selectStyles = useMemo(
        () => createModalPortalStyles<BulanOption>(portalHost, wrapperRef, 195),
        [portalHost],
    );

    const classNames = useMemo(
        () =>
            createModalSelectClassNames<BulanOption>({
                hasError,
                cursorMode: 'pointer',
            }),
        [hasError],
    );

    const handleChange = (selected: SingleValue<BulanOption>) => {
        onChange(selected ? selected.value : '');
    };

    return (
        <div ref={wrapperRef} className="relative">
            <Select<BulanOption, false>
                unstyled
                isSearchable
                isClearable={false}
                isDisabled={disabled}
                aria-label={ariaLabel ?? placeholder}
                aria-invalid={hasError && !disabled ? true : undefined}
                menuPlacement="auto"
                menuPosition="fixed"
                menuPortalTarget={portalHost}
                menuShouldScrollIntoView={false}
                maxMenuHeight={MODAL_SELECT_MAX_MENU_HEIGHT}
                options={options}
                value={selectedOption}
                onChange={handleChange}
                placeholder={placeholder}
                noOptionsMessage={NO_BULAN_OPTIONS_MESSAGE}
                formatOptionLabel={formatBulanOptionLabel}
                styles={selectStyles}
                classNames={classNames}
            />
        </div>
    );
}
