import { createContext, useContext, useMemo, useRef } from 'react';
import Select, {
    components,
    FormatOptionLabelMeta,
    GroupBase,
    MenuListProps,
} from 'react-select';
import {
    createModalPortalStyles,
    MODAL_SELECT_MAX_MENU_HEIGHT,
    useModalPortalHost,
} from '@/Components/Rkas/modalSelectPortal';
import { cn } from '@/lib/utils';
import { BAST_SELECT_CLASS_NAMES, SelectOption } from '../Bast/bastModalTheme';
import { BkuOption, formatIdr } from './types';

export interface NeoSelectTableColumn {
    key: string;
    header: string;
    widthClass: string;
    headerClassName?: string;
    cellClassName?: string;
}

export interface NeoSelectOption extends SelectOption {
    cells?: Record<string, string>;
    badge?: string;
}

export const BKU_TABLE_COLUMNS: NeoSelectTableColumn[] = [
    {
        key: 'tanggal',
        header: 'Tanggal',
        widthClass: 'w-[92px] shrink-0',
        cellClassName: 'tabular-nums text-[11.5px] font-semibold text-slate-500 dark:text-slate-400',
    },
    {
        key: 'nomor_nota',
        header: 'Nomor Nota',
        widthClass: 'w-[175px] shrink-0',
        cellClassName: 'truncate font-mono text-[11px] font-bold text-slate-700 dark:text-slate-200',
    },
    {
        key: 'uraian',
        header: 'Uraian',
        widthClass: 'min-w-[180px] flex-1',
        cellClassName:
            'line-clamp-2 text-[11.5px] font-semibold leading-snug text-slate-800 dark:text-slate-100',
    },
    {
        key: 'jumlah',
        header: 'Jumlah',
        widthClass: 'w-[115px] shrink-0 text-right',
        headerClassName: 'text-right',
        cellClassName: 'tabular-nums text-[11.5px] font-extrabold text-brand-700 dark:text-lime-300',
    },
];

export function buildBkuSelectOptions(bkuOptions: BkuOption[]): NeoSelectOption[] {
    return [
        { value: '', label: 'Tanpa BKU (Isi Manual)', badge: 'Manual' },
        ...bkuOptions.map((b) => ({
            value: String(b.id),
            label: `[${b.tanggal_display}] ${b.no_bukti || 'BKU'} — ${b.uraian} (${formatIdr(b.nominal)})`,
            cells: {
                tanggal: b.tanggal_display || '-',
                nomor_nota: b.no_bukti || 'BKU',
                uraian: b.uraian || '-',
                jumlah: formatIdr(b.nominal),
            },
        })),
    ];
}

const TableColumnsContext = createContext<NeoSelectTableColumn[] | undefined>(undefined);

function TableMenuList({
    children,
    ...props
}: MenuListProps<NeoSelectOption, false, GroupBase<NeoSelectOption>>) {
    const tableColumns = useContext(TableColumnsContext);

    return (
        <components.MenuList {...props}>
            {tableColumns && tableColumns.length > 0 && (
                <div className="sticky top-0 z-10 mb-1 rounded-t-xl border-b border-slate-200/80 bg-slate-50/95 px-3 py-2 backdrop-blur-sm dark:border-white/10 dark:bg-[#231F36]/95">
                    <div className="flex min-w-[580px] items-center gap-3">
                        {tableColumns.map((col) => (
                            <div
                                key={col.key}
                                className={cn(
                                    'text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-400',
                                    col.widthClass,
                                    col.headerClassName,
                                )}
                            >
                                {col.header}
                            </div>
                        ))}
                    </div>
                </div>
            )}
            {children}
        </components.MenuList>
    );
}

const TABLE_SELECT_COMPONENTS = {
    MenuList: TableMenuList,
};

interface NeoSelectProps {
    inputId?: string;
    options: NeoSelectOption[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    isSearchable?: boolean;
    isClearable?: boolean;
    isDisabled?: boolean;
    noOptionsText?: string;
    menuMaxWidth?: number;
    autoWidthMenu?: boolean;
    tableColumns?: NeoSelectTableColumn[];
}

/**
 * Select2 modern bergaya Neo-Bento (react-select + portal fixed zoom-aware)
 * dengan dukungan mode tabel kolom agar menu dropdown presisi di halaman maupun Modal.
 */
export default function NeoSelect({
    inputId,
    options,
    value,
    onChange,
    placeholder = 'Pilih...',
    isSearchable = true,
    isClearable = false,
    isDisabled = false,
    noOptionsText = 'Tidak ada pilihan yang cocok',
    menuMaxWidth = 520,
    autoWidthMenu = false,
    tableColumns,
}: NeoSelectProps) {
    const wrapperRef = useRef<HTMLDivElement>(null);
    const portalHost = useModalPortalHost(wrapperRef);
    const selectedOption = options.find((opt) => opt.value === value) ?? null;
    const hasTable = Boolean(tableColumns && tableColumns.length > 0);

    const portalStyles = useMemo(
        () =>
            createModalPortalStyles<NeoSelectOption>(
                portalHost,
                wrapperRef,
                autoWidthMenu ? 200 : 120,
                {
                    autoWidth: autoWidthMenu,
                    maxWidth: menuMaxWidth,
                },
            ),
        [portalHost, autoWidthMenu, menuMaxWidth],
    );

    const classNames = useMemo(
        () => ({
            ...BAST_SELECT_CLASS_NAMES,
            menu: () =>
                'z-[9999] my-1.5 overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-float dark:border-white/10 dark:bg-[#1A1728]',
            menuList: () =>
                hasTable
                    ? 'sikas-scroll max-h-72 space-y-0.5 overflow-auto'
                    : BAST_SELECT_CLASS_NAMES.menuList(),
            option: (state: { isSelected: boolean; isFocused: boolean }) =>
                cn(
                    BAST_SELECT_CLASS_NAMES.option(state),
                    hasTable && 'border-b border-slate-100/80 last:border-b-0 dark:border-white/5',
                ),
        }),
        [hasTable],
    );

    const formatOptionLabel = (
        option: NeoSelectOption,
        meta: FormatOptionLabelMeta<NeoSelectOption>,
    ) => {
        if (!hasTable || !tableColumns || meta.context === 'value') {
            return <span className="block truncate">{option.label}</span>;
        }

        if (!option.cells) {
            return (
                <div className="flex min-w-[580px] items-center justify-between gap-2 py-0.5">
                    <span className="font-bold text-slate-600 dark:text-slate-300">{option.label}</span>
                    {option.badge && (
                        <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:bg-white/10 dark:text-slate-400">
                            {option.badge}
                        </span>
                    )}
                </div>
            );
        }

        return (
            <div className="flex min-w-[580px] items-center gap-3">
                {tableColumns.map((col) => (
                    <div key={col.key} className={cn(col.widthClass, col.cellClassName)}>
                        {option.cells?.[col.key] || '-'}
                    </div>
                ))}
            </div>
        );
    };

    return (
        <div ref={wrapperRef} className="relative w-full">
            <TableColumnsContext.Provider value={tableColumns}>
                <Select<NeoSelectOption, false>
                    inputId={inputId}
                    unstyled
                    isSearchable={isSearchable}
                    isClearable={isClearable}
                    isDisabled={isDisabled}
                    menuPlacement="auto"
                    menuPosition="fixed"
                    menuShouldScrollIntoView={false}
                    maxMenuHeight={hasTable ? 288 : MODAL_SELECT_MAX_MENU_HEIGHT}
                    menuPortalTarget={portalHost}
                    styles={portalStyles}
                    components={hasTable ? TABLE_SELECT_COMPONENTS : undefined}
                    formatOptionLabel={hasTable ? formatOptionLabel : undefined}
                    options={options}
                    value={selectedOption}
                    onChange={(opt) => onChange(opt?.value ?? '')}
                    placeholder={placeholder}
                    noOptionsMessage={() => noOptionsText}
                    classNames={classNames}
                />
            </TableColumnsContext.Provider>
        </div>
    );
}
