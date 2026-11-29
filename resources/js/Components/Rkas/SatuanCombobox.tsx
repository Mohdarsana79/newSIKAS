import {
    createModalPortalStyles,
    createModalSelectClassNames,
    MODAL_SELECT_MAX_MENU_HEIGHT,
    useModalPortalHost,
} from '@/Components/Rkas/modalSelectPortal';
import { useMemo, useRef } from 'react';
import { InputActionMeta, SingleValue } from 'react-select';
import CreatableSelect from 'react-select/creatable';

interface SatuanOption {
    value: string;
    label: string;
}

interface SatuanComboboxProps {
    value: string;
    onChange: (value: string) => void;
    options: string[];
    placeholder?: string;
    ariaLabel?: string;
    readOnly?: boolean;
    disabled?: boolean;
    hasError?: boolean;
}

const FORMAT_CREATE_SATUAN_LABEL = (inputValue: string) => `Gunakan "${inputValue.trim()}"`;
const NO_SATUAN_OPTIONS_MESSAGE = () => 'Ketik satuan secara manual';

function findSatuanCaseInsensitive(
    options: SatuanOption[],
    target: string,
): SatuanOption | undefined {
    const key = target.trim().toLowerCase();
    if (!key) return undefined;
    return options.find((opt) => opt.value.toLowerCase() === key);
}

/**
 * Select2 Satuan berbasis `react-select/creatable`:
 * - Bisa diketik untuk mencari dari referensi satuan ARKAS.
 * - Jika satuan belum ada di daftar, dapat diketik manual (`Gunakan "..."`) dan otomatis
 *   tersimpan saat Enter, klik opsi, maupun saat berpindah kolom (blur).
 * - Dirender via portal ke `DialogPanel` (`[data-modal-panel="true"]`) dengan kompensasi CSS `zoom`
 *   agar presisi, bebas clipping, dan aman di dalam Headless UI Dialog Modal.
 */
export default function SatuanCombobox({
    value,
    onChange,
    options,
    placeholder = 'Pilih / ketik satuan',
    ariaLabel,
    readOnly = false,
    disabled = false,
    hasError = false,
}: SatuanComboboxProps) {
    const isLocked = readOnly || disabled;
    const wrapperRef = useRef<HTMLDivElement>(null);
    const typedInputRef = useRef<string>('');
    const portalHost = useModalPortalHost(wrapperRef);

    const selectOptions = useMemo<SatuanOption[]>(() => {
        const seen = new Set<string>();
        const list: SatuanOption[] = [];

        for (const raw of options) {
            const clean = String(raw || '').trim();
            if (!clean) continue;
            const key = clean.toLowerCase();
            if (!seen.has(key)) {
                seen.add(key);
                list.push({ value: clean, label: clean });
            }
        }

        const currentTrimmed = value.trim();
        if (currentTrimmed && !seen.has(currentTrimmed.toLowerCase())) {
            list.unshift({ value: currentTrimmed, label: currentTrimmed });
        }

        return list;
    }, [options, value]);

    const selectedOption = useMemo<SatuanOption | null>(() => {
        const clean = value.trim();
        if (!clean) return null;
        return findSatuanCaseInsensitive(selectOptions, clean) ?? { value: clean, label: clean };
    }, [selectOptions, value]);

    const handleSelectChange = (selected: SingleValue<SatuanOption>) => {
        typedInputRef.current = '';
        onChange(selected ? selected.value : '');
    };

    const handleCreateOption = (inputValue: string) => {
        const clean = inputValue.trim();
        typedInputRef.current = '';
        if (clean) {
            onChange(clean);
        }
    };

    const handleInputChange = (newValue: string, actionMeta: InputActionMeta) => {
        if (actionMeta.action === 'input-change') {
            typedInputRef.current = newValue;
        } else if (actionMeta.action === 'set-value' || actionMeta.action === 'menu-close') {
            typedInputRef.current = '';
        }
        return newValue;
    };

    const handleBlur = () => {
        const pending = typedInputRef.current.trim();
        typedInputRef.current = '';
        if (!pending || isLocked) return;

        const existing = findSatuanCaseInsensitive(selectOptions, pending);
        const resolved = existing ? existing.value : pending;
        if (resolved !== value) {
            onChange(resolved);
        }
    };

    const selectStyles = useMemo(
        () => createModalPortalStyles<SatuanOption>(portalHost, wrapperRef, 190),
        [portalHost],
    );

    const classNames = useMemo(
        () =>
            createModalSelectClassNames<SatuanOption>({
                hasError,
                cursorMode: 'text',
            }),
        [hasError],
    );

    return (
        <div ref={wrapperRef} className="relative">
            <CreatableSelect<SatuanOption, false>
                unstyled
                isSearchable
                isClearable={!isLocked}
                isDisabled={isLocked}
                aria-label={ariaLabel ?? placeholder}
                aria-invalid={hasError && !isLocked ? true : undefined}
                menuPlacement="auto"
                menuPosition="fixed"
                menuPortalTarget={portalHost}
                menuShouldScrollIntoView={false}
                maxMenuHeight={MODAL_SELECT_MAX_MENU_HEIGHT}
                createOptionPosition="first"
                options={selectOptions}
                value={selectedOption}
                onChange={handleSelectChange}
                onCreateOption={handleCreateOption}
                onInputChange={handleInputChange}
                onBlur={handleBlur}
                placeholder={placeholder}
                formatCreateLabel={FORMAT_CREATE_SATUAN_LABEL}
                noOptionsMessage={NO_SATUAN_OPTIONS_MESSAGE}
                isValidNewOption={(inputValue) => {
                    const clean = inputValue.trim();
                    if (!clean) return false;
                    return !findSatuanCaseInsensitive(selectOptions, clean);
                }}
                styles={selectStyles}
                classNames={classNames}
            />
        </div>
    );
}
