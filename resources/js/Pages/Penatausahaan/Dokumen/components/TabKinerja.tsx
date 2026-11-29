import DokumenBkuTab from './DokumenBkuTab';

interface Props {
    auth: any;
    kinerjaPenganggarans: { id: number; tahun_anggaran: string }[];
}

export default function TabKinerja({ kinerjaPenganggarans }: Props) {
    return (
        <DokumenBkuTab
            variantKey="kinerja"
            penganggarans={kinerjaPenganggarans}
            penganggaranFk="kinerja_penganggaran_id"
            bkuFk="kinerja_buku_kas_umum_id"
            apiRouteName="kinerja-api.dokumen.data"
            storeRouteName="kinerja-dokumen.store"
            destroyRouteName="kinerja-dokumen.destroy"
        />
    );
}
