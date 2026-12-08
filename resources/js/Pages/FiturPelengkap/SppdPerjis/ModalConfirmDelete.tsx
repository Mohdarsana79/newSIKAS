import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import IconTile from '@/Components/ui/IconTile';
import { AlertTriangle } from 'lucide-react';

export default function ModalConfirmDelete({
    show,
    onClose,
    onConfirm,
    title,
    message,
}: {
    show: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title?: string;
    message?: string;
}) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="sm">
            <div className="relative overflow-hidden rounded-[26px] bg-white px-6 py-6 text-center dark:bg-[#15131F]">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden rounded-[26px]">
                    <div className="absolute -right-12 -top-16 h-40 w-40 rounded-full bg-pastel-rose/75 blur-3xl dark:bg-rose-500/15" />
                    <div className="absolute -bottom-12 -left-12 h-32 w-32 rounded-full bg-pastel-amber/50 blur-3xl dark:bg-amber-500/10" />
                </div>
                <div className="relative mx-auto mb-4 flex justify-center">
                    <IconTile tone="rose" size="lg">
                        <AlertTriangle />
                    </IconTile>
                </div>
                <h3 className="relative text-[15px] font-extrabold leading-6 text-slate-900 dark:text-white">
                    {title || 'Konfirmasi Hapus'}
                </h3>
                <div className="relative mt-2">
                    <p className="text-[11.5px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                        {message || 'Apakah Anda yakin ingin menghapus data ini? Aksi ini tidak dapat dibatalkan.'}
                    </p>
                </div>
                <div className="relative mt-6 flex justify-center gap-2">
                    <SecondaryButton type="button" onClick={onClose}>
                        Batal
                    </SecondaryButton>
                    <DangerButton
                        type="button"
                        onClick={() => {
                            onConfirm();
                            onClose();
                        }}
                    >
                        Ya, Hapus
                    </DangerButton>
                </div>
            </div>
        </Modal>
    );
}
