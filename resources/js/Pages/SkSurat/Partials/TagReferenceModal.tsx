import SecondaryButton from '@/Components/SecondaryButton';
import { ArrowLeft, BookOpen } from 'lucide-react';
import { SkModalShell } from './SkModalShell';
import TagReferenceCatalog from './TagReferenceCatalog';
import { SkTagGroup } from './types';

interface Props {
    show: boolean;
    onClose: () => void;
    catalog: SkTagGroup[];
}

export default function TagReferenceModal({ show, onClose, catalog = [] }: Props) {
    const totalTags = catalog.reduce((sum, g) => sum + g.items.length, 0);

    return (
        <SkModalShell
            show={show}
            onClose={onClose}
            size="fullscreen"
            maxWidth="full"
            tone="sky"
            icon={<BookOpen />}
            title="Referensi Tag newSIKAS"
            subtitle="Daftar lengkap referensi tag data sekolah, penganggaran BOSP, belanja BKU, penerimaan dana, PTK, gambar kop/logo, & tabel baris dinamis."
            headerStats={[
                { label: 'Kategori Data', value: `${catalog.length} grup`, accent: 'sky' },
                { label: 'Total Tag', value: `${totalTags} tag`, accent: 'lime' },
            ]}
            footer={
                <div className="mx-auto flex w-full max-w-[1440px] items-center justify-between gap-2">
                    <span className="hidden text-[11px] font-medium text-slate-400 sm:inline dark:text-slate-500">
                        Salin kode tag persis dengan format {'${...}'} ke dalam dokumen template Word (.docx).
                    </span>
                    <SecondaryButton type="button" onClick={onClose} className="min-h-[42px] w-full justify-center sm:w-auto">
                        <ArrowLeft className="h-4 w-4" />
                        Tutup Referensi
                    </SecondaryButton>
                </div>
            }
        >
            <div className="mx-auto max-w-[1440px]">
                <TagReferenceCatalog catalog={catalog} />
            </div>
        </SkModalShell>
    );
}
