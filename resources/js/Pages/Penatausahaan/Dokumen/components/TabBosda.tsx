import DokumenBkuTab from './DokumenBkuTab';

interface Props {
    auth: any;
    bosdaPenganggarans: { id: number; tahun_anggaran: string }[];
}

export default function TabBosda({ bosdaPenganggarans }: Props) {
    return (
        <DokumenBkuTab
            variantKey="bosda"
            penganggarans={bosdaPenganggarans}
            penganggaranFk="bosda_penganggaran_id"
            bkuFk="bosda_buku_kas_umum_id"
            apiRouteName="bosda-api.dokumen.data"
            storeRouteName="bosda-dokumen.store"
            destroyRouteName="bosda-dokumen.destroy"
        />
    );
}
