import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { AlertTriangle, Info, Trash2 } from 'lucide-react';
import { SkModalShell } from './SkModalShell';

interface Props {
    show: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title?: string;
    message?: string;
    confirmText?: string;
    cancelText?: string;
    type?: 'danger' | 'warning' | 'info';
    loading?: boolean;
}

export default function ConfirmModal({
    show,
    onClose,
    onConfirm,
    title = 'Konfirmasi Tindakan',
    message = 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
    confirmText = 'Ya, Lanjutkan',
    cancelText = 'Batal',
    type = 'danger',
    loading = false,
}: Props) {
    const isDanger = type === 'danger';
    const isWarning = type === 'warning';

    return (
        <SkModalShell
            show={show}
            onClose={onClose}
            size="compact"
            maxWidth="md"
            tone={isDanger ? 'rose' : isWarning ? 'amber' : 'violet'}
            icon={isDanger ? <Trash2 /> : isWarning ? <AlertTriangle /> : <Info />}
            title={title}
            subtitle="Konfirmasi tindakan sebelum melanjutkan"
            disabledClose={loading}
            footer={
                <div className="flex w-full flex-wrap justify-end gap-2">
                    <SecondaryButton
                        type="button"
                        onClick={onClose}
                        disabled={loading}
                        className="min-h-[42px] flex-1 justify-center sm:flex-none"
                    >
                        {cancelText}
                    </SecondaryButton>
                    {isDanger ? (
                        <DangerButton
                            type="button"
                            onClick={onConfirm}
                            disabled={loading}
                            className="min-h-[42px] flex-1 justify-center sm:flex-none"
                        >
                            {loading ? 'Memproses...' : confirmText}
                        </DangerButton>
                    ) : (
                        <PrimaryButton
                            type="button"
                            onClick={onConfirm}
                            disabled={loading}
                            className="min-h-[42px] flex-1 justify-center sm:flex-none"
                        >
                            {loading ? 'Memproses...' : confirmText}
                        </PrimaryButton>
                    )}
                </div>
            }
        >
            <div className="rounded-2xl border border-white bg-white p-4 text-[12px] font-medium leading-relaxed text-slate-600 shadow-card dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300">
                {message}
            </div>
        </SkModalShell>
    );
}
