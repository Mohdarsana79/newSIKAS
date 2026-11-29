import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { PropsWithChildren } from 'react';
import { cn } from '@/lib/utils';

export default function Modal({
    children,
    show = false,
    maxWidth = '2xl',
    closeable = true,
    onClose = () => { },
    mobileSheet = true,
    panelClassName,
    overlayClassName,
    ariaLabelledBy,
    ariaDescribedBy,
}: PropsWithChildren<{
    show: boolean;
    maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl' | 'full';
    closeable?: boolean;
    onClose: CallableFunction;
    /** Di layar Android (< md), tampilkan sebagai Bottom Sheet yang meluncur dari bawah. */
    mobileSheet?: boolean;
    /** Kelas tambahan untuk panel dialog (mis. sudut/aksen halaman auth). */
    panelClassName?: string;
    /** Kelas tambahan untuk lapisan latar dialog. */
    overlayClassName?: string;
    /** id elemen judul dialog, untuk pembaca layar. */
    ariaLabelledBy?: string;
    /** id elemen deskripsi dialog, untuk pembaca layar. */
    ariaDescribedBy?: string;
}>) {
    const close = () => {
        if (closeable) {
            onClose();
        }
    };

    const isFullscreen = maxWidth === 'full';
    const useBottomSheet = mobileSheet && !isFullscreen;

    const maxWidthClass = {
        sm: 'md:max-w-sm',
        md: 'md:max-w-md',
        lg: 'md:max-w-lg',
        xl: 'md:max-w-xl',
        '2xl': 'md:max-w-2xl',
        '3xl': 'md:max-w-3xl',
        '4xl': 'md:max-w-4xl',
        '5xl': 'md:max-w-5xl',
        '6xl': 'md:max-w-6xl',
        '7xl': 'md:max-w-7xl',
        full: 'max-w-none w-full h-screen min-h-screen',
    }[maxWidth];

    return (
        <Transition show={show} leave="duration-200">
            <Dialog
                as="div"
                id="modal"
                aria-labelledby={ariaLabelledBy}
                aria-describedby={ariaDescribedBy}
                className={cn(
                    'fixed inset-0 z-50 transition-all',
                    isFullscreen ? 'overflow-hidden' : 'overflow-y-auto',
                )}
                onClose={close}
            >
                <TransitionChild
                    enter="ease-out duration-300"
                    enterFrom="opacity-0"
                    enterTo="opacity-100"
                    leave="ease-in duration-200"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <div className={cn('fixed inset-0 backdrop-blur-sm', overlayClassName ?? 'bg-slate-950/55')} />
                </TransitionChild>

                <div
                    className={cn(
                        'flex min-h-full',
                        isFullscreen
                            ? 'h-screen items-stretch justify-stretch p-0'
                            : useBottomSheet
                                ? 'items-end justify-center p-0 md:items-center md:p-6'
                                : 'items-center justify-center p-4 sm:p-6',
                    )}
                >
                    <TransitionChild
                        as="div"
                        className={cn('w-full', isFullscreen && 'h-full')}
                        enter="ease-out duration-300"
                        enterFrom={
                            isFullscreen
                                ? 'opacity-0'
                                : useBottomSheet
                                    ? 'opacity-0 translate-y-12 md:translate-y-0 md:scale-[0.97]'
                                    : 'opacity-0 translate-y-4 sm:translate-y-0 sm:scale-[0.97]'
                        }
                        enterTo={isFullscreen ? 'opacity-100' : 'opacity-100 translate-y-0 md:scale-100'}
                        leave="ease-in duration-200"
                        leaveFrom={isFullscreen ? 'opacity-100' : 'opacity-100 translate-y-0 md:scale-100'}
                        leaveTo={
                            isFullscreen
                                ? 'opacity-0'
                                : useBottomSheet
                                    ? 'opacity-0 translate-y-12 md:translate-y-0 md:scale-[0.97]'
                                    : 'opacity-0 translate-y-4 sm:translate-y-0 sm:scale-[0.97]'
                        }
                    >
                        <DialogPanel
                            data-modal-panel="true"
                            className={cn(
                                'mx-auto transform bg-white transition-all dark:bg-[#15131F] md:w-full',
                                isFullscreen
                                    ? 'overflow-hidden rounded-none border-0 shadow-none'
                                    : useBottomSheet
                                        ? 'max-h-[92dvh] overflow-y-auto overscroll-contain rounded-t-[28px] border border-white/70 pb-safe shadow-float md:max-h-none md:overflow-visible md:rounded-[26px] md:pb-0 dark:border-white/10'
                                        : 'overflow-visible rounded-[26px] border border-white/70 shadow-float dark:border-white/10',
                                maxWidthClass,
                                panelClassName,
                            )}
                        >
                            {useBottomSheet && (
                                <div className="sticky top-0 z-20 flex justify-center bg-inherit pt-2.5 pb-1 md:hidden">
                                    <span className="h-1.5 w-11 rounded-full bg-slate-200 dark:bg-white/15" />
                                </div>
                            )}
                            {children}
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </Dialog>
        </Transition>
    );
}
