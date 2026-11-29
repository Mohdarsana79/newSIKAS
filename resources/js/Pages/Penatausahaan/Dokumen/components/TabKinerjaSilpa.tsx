import DokumenBkuTab from './DokumenBkuTab';

interface Props {
    auth: any;
    kinerjaSilpaPenganggarans: { id: number; tahun_anggaran: string }[];
}

export default function TabKinerjaSilpa({ kinerjaSilpaPenganggarans }: Props) {
    return (
        <DokumenBkuTab
            variantKey="kinerja_silpa"
            penganggarans={kinerjaSilpaPenganggarans}
            penganggaranFk="kinerja_silpa_penganggaran_id"
            bkuFk="kinerja_silpa_buku_kas_umum_id"
            apiRouteName="kinerja-silpa-api.dokumen.data"
            storeRouteName="kinerja-silpa-dokumen.store"
            destroyRouteName="kinerja-silpa-dokumen.destroy"
        />
    );
}
