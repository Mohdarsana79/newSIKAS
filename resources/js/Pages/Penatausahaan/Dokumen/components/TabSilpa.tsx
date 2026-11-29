import DokumenBkuTab from './DokumenBkuTab';

interface Props {
    auth: any;
    silpaPenganggarans: { id: number; tahun_anggaran: string }[];
}

export default function TabSilpa({ silpaPenganggarans }: Props) {
    return (
        <DokumenBkuTab
            variantKey="silpa"
            penganggarans={silpaPenganggarans}
            penganggaranFk="silpa_penganggaran_id"
            bkuFk="silpa_buku_kas_umum_id"
            apiRouteName="silpa-api.dokumen.data"
            storeRouteName="silpa-dokumen.store"
            destroyRouteName="silpa-dokumen.destroy"
        />
    );
}
